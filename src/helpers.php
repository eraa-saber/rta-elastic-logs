<?php

use Rta\ElasticLogs\LogManager;

if (! function_exists('elastic_log')) {
    /**
     * elastic_log('user_actions', [...]) or elastic_log([...]) for the default store.
     * Never throws; returns false when the log could not be written.
     *
     * @param string|array $store
     */
    function elastic_log($store, array $data = []): bool
    {
        return app(LogManager::class)->write($store, $data);
    }
}
