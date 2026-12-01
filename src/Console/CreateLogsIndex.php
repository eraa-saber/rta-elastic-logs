<?php

namespace Rta\ElasticLogs\Console;

use Illuminate\Console\Command;
use Rta\ElasticLogs\KibanaDataViews;

class CreateLogsIndex extends Command
{
    use ResolvesLogType;

    protected $signature = 'elasticsearch:create-logs-index
                            {--store= : Dynamic store name, as passed to ElasticLog::write()}
                            {--type= : Log type key registered under log_types in config/elasticsearch.php}
                            {--month= : Period to create, matching the rotation: 2026-11-18, 2026-11 or 2026 (defaults to now; ignored for single)}';

    protected $description = 'Register a store\'s template, create its current index and its Kibana data view (optional: writes do this on their own)';

    public function handle()
    {
        if (! ($service = $this->resolveService())) {
            return self::FAILURE;
        }

        $month = $this->option('month');
        $index = $service->indexFor($month);

        $this->line("Rotation: {$service->rotation()}");

        if ($service->createIndexIfMissing($month)) {
            $this->info("Index {$index} created.");
        } else {
            $this->info("Index {$index} already exists.");
        }

        $this->ensureDataView($service);

        return self::SUCCESS;
    }

    /**
     * Kibana is optional: a failure here is reported but does not fail the
     * command, since the index itself is already in place.
     */
    protected function ensureDataView($service): void
    {
        $kibana = app(KibanaDataViews::class);
        $pattern = $service->dataViewPattern();

        if (! $kibana->enabled()) {
            $this->line("Kibana: skipped (set KIBANA_HOST to create the data view {$pattern}).");
            return;
        }

        try {
            if ($kibana->ensureFor($service)) {
                $this->info("Kibana data view {$pattern} created.");
            } else {
                $this->info("Kibana data view {$pattern} already exists.");
            }
        } catch (\Throwable $e) {
            $this->warn("Kibana data view {$pattern} not created: {$e->getMessage()}");
        }
    }
}
