<?php
// config/elasticsearch.php

return [
    'hosts' => [
        env('ELASTIC_HOST', 'https://localhost:9200'),
    ],

    'username' => env('ELASTIC_USERNAME'),
    'password' => env('ELASTIC_PASSWORD'),

    // The server ships with a self-signed certificate, so verification is off by
    // default. Point ELASTIC_CA_CERT at the cluster's http_ca.crt to turn it on.
    'ssl_verify' => env('ELASTIC_SSL_VERIFY', false),
    'ca_cert' => env('ELASTIC_CA_CERT'),

    // Kibana (optional). When KIBANA_HOST is set, each store's data view is created
    // on its first write (and by create-logs-index), so it shows up in Discover with
    // no one opening Kibana. Username and password fall back to the Elasticsearch
    // ones above when left empty.
    'kibana' => [
        'host' => env('KIBANA_HOST'),
        'username' => env('KIBANA_USERNAME'),
        'password' => env('KIBANA_PASSWORD'),
        'space' => env('KIBANA_SPACE'),
        'timeout' => env('KIBANA_TIMEOUT', 5),
    ],

    // ElasticLog::write('user_actions', [...]) — no class or config needed per store.
    // Store used when no name is given: ElasticLog::write([...]).
    'default_store' => env('ELASTIC_LOGS_DEFAULT_STORE', 'app_logs'),

    // Prepended to every dynamic store's index, e.g. "rta" -> "rta_user_actions-2026.11".
    // Set it when several projects share one Elasticsearch.
    'logs_prefix' => env('ELASTIC_LOGS_PREFIX', ''),

    // Register each store's template (and Kibana data view) on first use.
    'auto_setup' => env('ELASTIC_LOGS_AUTO_SETUP', true),

    // Send writes through the queue so requests never wait for Elasticsearch.
    'queue' => [
        'enabled' => env('ELASTIC_LOGS_QUEUE', false),
        'connection' => env('ELASTIC_LOGS_QUEUE_CONNECTION'),
        'name' => env('ELASTIC_LOGS_QUEUE_NAME'),
    ],

    // Values of these keys are replaced with "********" at any depth before storing.
    'hidden_keys' => [
        'password', 'password_confirmation', 'current_password', 'token', 'access_token',
        'refresh_token', 'authorization', 'secret', 'api_key', 'client_secret',
    ],

    // request, response and message are cut to this many characters (0 = no limit).
    'max_text_length' => env('ELASTIC_LOGS_MAX_TEXT_LENGTH', 20000),

    // How each store's indices are split: daily, monthly, yearly or single.
    //   daily -> "{prefix}-2026.11.18", monthly -> "{prefix}-2026.11",
    //   yearly -> "{prefix}-2026",      single -> "{prefix}"
    'rotation' => env('ELASTIC_LOGS_ROTATION', 'monthly'),

    // Optional per-store override: a dynamic store's name, or a custom service's
    // prefix key. Empty = use 'rotation'.
    'rotations' => [
        // 'user_actions' => 'yearly',
        // 'external_api_logs_index' => env('ELASTIC_EXTERNAL_API_LOGS_ROTATION'),
    ],

    // --- Custom services (optional, advanced) ---------------------------------
    // Only for a store that needs its own mapping or a SQL backfill: a class
    // extending Rta\ElasticLogs\LogSearchService. Index name prefixes, one per
    // custom store; the key is what the service returns from indexConfigKey().
    // 'external_api_logs_index' => env('ELASTIC_EXTERNAL_API_LOGS_INDEX', 'external_api_logs'),

    // Log types the console commands accept via --type. "tables" lists the SQL tables
    // elasticsearch:backfill-logs reads from (optional).
    'log_types' => [
        // 'external' => [
        //     'service' => \App\Services\Elasticsearch\ExternalApiLogsSearchService::class,
        //     'tables' => [
        //         'live' => 'external_api_logs',
        //     ],
        // ],
    ],
];
