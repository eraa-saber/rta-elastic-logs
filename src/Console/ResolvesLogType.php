<?php

namespace Rta\ElasticLogs\Console;

use Rta\ElasticLogs\LogManager;
use Rta\ElasticLogs\LogSearchService;

/**
 * Shared store resolution for the commands: --store=<name> for a dynamic store,
 * or --type=<key> for a custom service registered under log_types.
 */
trait ResolvesLogType
{
    protected ?LogSearchService $resolvedService = null;

    protected function resolveService(): ?LogSearchService
    {
        $store = $this->hasOption('store') ? $this->option('store') : null;

        if (! $store && ! $this->option('type')) {
            $this->error($this->hasOption('store') ? 'Pass --store=<name> or --type=<key>.' : 'Pass --type=<key>.');
            return null;
        }

        // Resolving must not create anything: a mistyped --store would leave a
        // template and a Kibana data view behind.
        $autoSetup = LogSearchService::$autoSetup;
        LogSearchService::$autoSetup = false;

        try {
            if ($store) {
                return $this->resolvedService = app(LogManager::class)->store($store);
            }

            if (! ($config = $this->logTypeConfig())) {
                return null;
            }

            return $this->resolvedService = app($config['service']);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return null;
        } finally {
            LogSearchService::$autoSetup = $autoSetup;
        }
    }

    /**
     * @return array{service: class-string, tables: array<string, string>}|null
     */
    protected function logTypeConfig(): ?array
    {
        $type = $this->option('type');
        $types = config('elasticsearch.log_types', []);

        if (empty($types)) {
            $this->error('No log types registered in config/elasticsearch.php (log_types).');
            return null;
        }

        if (! isset($types[$type])) {
            $this->error("Unknown --type={$type}. Available: " . implode(', ', array_keys($types)));
            return null;
        }

        return $types[$type];
    }
}
