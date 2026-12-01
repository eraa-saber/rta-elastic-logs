<?php

namespace Rta\ElasticLogs;

use Illuminate\Support\Facades\Log;
use Rta\ElasticLogs\Jobs\WriteLog;

/**
 * Entry point behind the ElasticLog facade and the elastic_log() helper.
 * Writing never throws: a failure is logged to the app's log and false is returned.
 */
class LogManager
{
    /** @var array<string, DynamicLogStore> */
    protected array $stores = [];

    public function store(?string $name = null): DynamicLogStore
    {
        $name = DynamicLogStore::normalizeName($name ?? $this->defaultStore());

        return $this->stores[$name] ??= new DynamicLogStore($name);
    }

    public function defaultStore(): string
    {
        return (string) config('elasticsearch.default_store', 'app_logs');
    }

    /**
     * ElasticLog::write('user_actions', [...]) or ElasticLog::write([...]) for the default store.
     *
     * @param string|array $store
     */
    public function write($store, array $data = []): bool
    {
        if (is_array($store)) {
            [$store, $data] = [null, $store];
        }

        try {
            $logStore = $this->store($store);
            $doc = $logStore->buildDocument($data);

            if (config('elasticsearch.queue.enabled')) {
                WriteLog::dispatch($logStore->name(), $doc)
                    ->onConnection(config('elasticsearch.queue.connection'))
                    ->onQueue(config('elasticsearch.queue.name'));

                return true;
            }

            $logStore->writeDocument($doc);

            return true;
        } catch (\Throwable $e) {
            Log::warning('elastic-logs: write failed', [
                'store' => is_string($store) ? $store : $this->defaultStore(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Free-text search (best matches first); an empty query returns the latest logs.
     * Each document comes back with its _index and _id.
     *
     * @return array<int, array>
     */
    public function search(?string $store, string $query = '', int $size = 50): array
    {
        $logStore = $this->store($store);

        if (trim($query) === '') {
            $hits = $logStore->latest($size);
        } else {
            $hits = $logStore->search($query, $size)['hits']['hits'] ?? [];
        }

        return array_map(fn ($hit) => ['_index' => $hit['_index'], '_id' => $hit['_id']] + $hit['_source'], $hits);
    }
}
