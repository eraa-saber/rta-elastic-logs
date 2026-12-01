<?php

namespace Rta\ElasticLogs;

use Illuminate\Support\Str;

/**
 * A log store known only by name — no class, no config entry. Every dynamic
 * store shares one fixed mapping, so any payload can be logged without type
 * clashes or a growing field list:
 *
 *   created_at, level, action, message, status    -> searchable fields
 *   request, response                               -> full text (JSON-encoded)
 *   user_id, user_name, ip, method, url, user_agent -> filled from the current request
 *   app, env                                        -> which project wrote it
 *   data                                            -> everything else (flattened)
 */
class DynamicLogStore extends LogSearchService
{
    /** Top-level fields a caller may set directly; any other key goes under "data". */
    public const FIELDS = ['action', 'message', 'level', 'status', 'request', 'response', 'created_at'];

    /** Request context captured automatically; a caller may override any of them. */
    public const CONTEXT_FIELDS = ['user_id', 'user_name', 'ip', 'method', 'url', 'user_agent'];

    protected string $name;

    public function __construct(string $name)
    {
        $this->name = static::normalizeName($name);

        parent::__construct();
    }

    /**
     * Turns any label into a valid index name: "User Actions", "userActions" and
     * "user-actions" all become "user_actions".
     */
    public static function normalizeName(string $name): string
    {
        // Split camelCase and acronyms: "userActions" -> "user_Actions", "SMSLogs" -> "SMS_Logs"
        $normalized = preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/'], '$1_$2', trim($name));
        $normalized = preg_replace('/[^a-z0-9_]+/', '_', strtolower($normalized));
        $normalized = trim(preg_replace('/_+/', '_', $normalized), '_');

        if ($normalized === '') {
            throw new \InvalidArgumentException("Invalid log store name '{$name}': use letters, digits or underscores.");
        }

        return $normalized;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** Also the key looked up under elasticsearch.rotations. */
    protected function indexConfigKey(): string
    {
        return $this->name;
    }

    /** "{ELASTIC_LOGS_PREFIX}_{name}", or just the name when no prefix is set. */
    protected function resolvePrefix(): string
    {
        $prefix = trim((string) config('elasticsearch.logs_prefix'));

        return ($prefix !== '' ? static::normalizeName($prefix) . '_' : '') . $this->name;
    }

    public function mapping(): array
    {
        $keyword = ['type' => 'keyword', 'ignore_above' => 1024];

        return [
            // Unknown top-level fields are kept in _source but never mapped.
            'dynamic' => false,
            'properties' => [
                'created_at' => ['type' => 'date'],
                'level' => $keyword,
                'action' => $keyword,
                'message' => ['type' => 'text', 'fields' => ['keyword' => $keyword]],
                'status' => $keyword,
                'request' => ['type' => 'text'],
                'response' => ['type' => 'text'],
                'user_id' => $keyword,
                'user_name' => $keyword,
                'ip' => ['type' => 'ip', 'ignore_malformed' => true],
                'method' => $keyword,
                'url' => ['type' => 'keyword', 'ignore_above' => 2048],
                'user_agent' => ['type' => 'text'],
                'app' => $keyword,
                'env' => $keyword,
                'data' => ['type' => 'flattened', 'ignore_above' => 8191],
            ],
        ];
    }

    protected function searchableFields(): array
    {
        return ['action', 'message', 'status', 'request', 'response', 'user_name', 'url', 'data'];
    }

    /** Lets backfill-logs read SQL rows into a dynamic store too. */
    public function toDocument(object $log, string $source): array
    {
        $row = json_decode(json_encode($log), true) ?: [];
        unset($row['id']);

        return $this->buildDocument($row + ['data' => ['log_id' => $log->id ?? null, 'source' => $source]], false);
    }

    /**
     * Builds the stored document from what the caller passed. Runs in the request,
     * so the user/IP/URL are captured even when the write itself is queued.
     */
    public function buildDocument(array $data, bool $withContext = true): array
    {
        $data = $this->mask($data);
        $known = array_intersect_key($data, array_flip(array_merge(self::FIELDS, self::CONTEXT_FIELDS)));
        $extra = array_diff_key($data, $known);

        if (isset($extra['data']) && is_array($extra['data'])) {
            $extra = $extra['data'] + array_diff_key($extra, ['data' => true]);
        }

        $context = $withContext ? $this->requestContext() : [];

        $doc = [
            'created_at' => $this->toIso($known['created_at'] ?? null) ?? now()->toIso8601String(),
            'level' => isset($known['level']) ? (string) $known['level'] : 'info',
            'action' => isset($known['action']) ? (string) $known['action'] : null,
            'message' => isset($known['message']) ? $this->limitText($this->toText($known['message'])) : null,
            'status' => isset($known['status']) ? (string) (is_bool($known['status']) ? var_export($known['status'], true) : $known['status']) : null,
            'request' => isset($known['request']) ? $this->limitText($this->toText($known['request'])) : null,
            'response' => isset($known['response']) ? $this->limitText($this->toText($known['response'])) : null,
            'app' => config('app.name'),
            'env' => app()->environment(),
        ];

        foreach (self::CONTEXT_FIELDS as $field) {
            $value = array_key_exists($field, $known) ? $known[$field] : ($context[$field] ?? null);
            $doc[$field] = $value === null ? null : (string) $value;
        }

        if (! empty($extra)) {
            // Plain arrays only: models, collections and objects are serialised first.
            $doc['data'] = json_decode(json_encode($extra, JSON_PARTIAL_OUTPUT_ON_ERROR), true);
        }

        return array_filter($doc, fn ($value) => $value !== null && $value !== '');
    }

    /** Writes a document built by buildDocument(). */
    public function writeDocument(array $doc): void
    {
        $this->client->index([
            'index' => $this->indexFor($doc['created_at'] ?? null),
            'body' => $doc,
        ]);
    }

    public function write(array $data): void
    {
        $this->writeDocument($this->buildDocument($data));
    }

    /** Newest logs first. */
    public function latest(int $size = 50): array
    {
        return $this->client->search([
            'index' => $this->searchIndex(),
            'ignore_unavailable' => true,
            'allow_no_indices' => true,
            'body' => [
                'size' => $size,
                'sort' => [['created_at' => ['order' => 'desc', 'unmapped_type' => 'date']]],
                'query' => ['match_all' => (object) []],
            ],
        ])->asArray()['hits']['hits'] ?? [];
    }

    /** User, IP and URL of the current HTTP request; empty in console/queue runs. */
    protected function requestContext(): array
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return [];
        }

        $request = request();
        $user = null;

        try {
            $user = $request->user();
        } catch (\Throwable $e) {
            // No auth configured for this request.
        }

        return [
            'user_id' => $user ? $user->getAuthIdentifier() : null,
            'user_name' => $user ? ($user->name ?? $user->email ?? null) : null,
            'ip' => $request->ip(),
            'method' => $request->method(),
            'url' => Str::limit($request->fullUrl(), 2000, ''),
            'user_agent' => $request->userAgent(),
        ];
    }

    /** Replaces the values of sensitive keys (password, token, ...) at any depth. */
    protected function mask($value)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? json_encode($this->mask($decoded), JSON_UNESCAPED_UNICODE) : $value;
        }

        if (is_object($value)) {
            $value = json_decode(json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR), true);
        }

        if (! is_array($value)) {
            return $value;
        }

        $hidden = array_map('strtolower', (array) config('elasticsearch.hidden_keys', []));

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && in_array(strtolower($key), $hidden, true)
                ? '********'
                : $this->mask($item);
        }

        return $value;
    }

    protected function limitText(?string $text): ?string
    {
        $max = (int) config('elasticsearch.max_text_length', 20000);

        return ($text === null || $max <= 0) ? $text : Str::limit($text, $max);
    }
}
