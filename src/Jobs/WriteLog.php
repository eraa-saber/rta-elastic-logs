<?php

namespace Rta\ElasticLogs\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Rta\ElasticLogs\LogManager;

/**
 * Queued write, used when ELASTIC_LOGS_QUEUE=true. The document is built in the
 * request (user, IP, URL already captured), so the job only sends it.
 */
class WriteLog implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public string $store, public array $document)
    {
    }

    public function handle(LogManager $logs): void
    {
        $logs->store($this->store)->writeDocument($this->document);
    }
}
