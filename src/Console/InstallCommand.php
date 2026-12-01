<?php

namespace Rta\ElasticLogs\Console;

use Illuminate\Console\Command;

/**
 * One-time setup in a host app: publishes the config and appends the connection
 * keys to .env when they are missing. The example custom service is published
 * only with --with-example; plain ElasticLog::write() needs no class.
 */
class InstallCommand extends Command
{
    protected $signature = 'elastic-logs:install
                            {--with-example : Also publish an example custom service class}
                            {--force : Overwrite files that were already published}';

    protected $description = 'Publish the Elasticsearch logs config and add the .env keys';

    public function handle()
    {
        $this->callSilent('vendor:publish', [
            '--tag' => 'elastic-logs-config',
            '--force' => $this->option('force'),
        ]);
        $this->info('Published config/elasticsearch.php');

        if ($this->option('with-example')) {
            $this->callSilent('vendor:publish', [
                '--tag' => 'elastic-logs-stubs',
                '--force' => $this->option('force'),
            ]);
            $this->info('Published app/Services/Elasticsearch/ExampleLogsSearchService.php');
        }

        $this->appendEnvKeys();

        $this->newLine();
        $this->line('Next steps:');
        $this->line('  1. Set ELASTIC_PASSWORD in .env (and KIBANA_HOST if Kibana is not on http://localhost:5601)');
        $this->line('  2. php artisan config:clear');
        $this->line("  3. Log from anywhere: ElasticLog::write('user_actions', ['action' => 'login']);");
        $this->line('     The index and the Kibana data view are created on the first write.');

        return self::SUCCESS;
    }

    protected function appendEnvKeys(): void
    {
        $path = base_path('.env');

        if (! file_exists($path)) {
            $this->warn('.env not found — add the ELASTIC_* keys yourself.');
            return;
        }

        $env = file_get_contents($path);
        $keys = [
            'ELASTIC_HOST' => 'https://localhost:9200',
            'ELASTIC_USERNAME' => 'elastic',
            'ELASTIC_PASSWORD' => '',
            'ELASTIC_SSL_VERIFY' => 'false',
            'ELASTIC_CA_CERT' => '',
            'ELASTIC_LOGS_ROTATION' => 'monthly',
            'ELASTIC_LOGS_DEFAULT_STORE' => 'app_logs',
            'ELASTIC_LOGS_PREFIX' => '',
            'ELASTIC_LOGS_QUEUE' => 'false',
            'KIBANA_HOST' => 'http://localhost:5601',
        ];

        $missing = array_filter($keys, fn ($key) => ! preg_match('/^' . $key . '=/m', $env), ARRAY_FILTER_USE_KEY);

        if (empty($missing)) {
            return;
        }

        $lines = PHP_EOL;
        foreach ($missing as $key => $value) {
            $lines .= "{$key}={$value}" . PHP_EOL;
        }

        file_put_contents($path, rtrim($env) . PHP_EOL . $lines);
        $this->info('Added ' . implode(', ', array_keys($missing)) . ' to .env');
    }
}
