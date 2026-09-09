<?php

use Illuminate\Support\Str;

return [

    'domain' => env('HORIZON_DOMAIN'),

    'path' => env('HORIZON_PATH', 'horizon'),

    'use' => 'default',

    'prefix' => env('HORIZON_PREFIX', Str::slug(env('APP_NAME', 'bagisto'), '_').'_horizon:'),

    'middleware' => ['web'],

    'waits' => [
        'redis:default' => 60,
    ],

    'trim' => [
        'recent'        => 60,
        'pending'       => 60,
        'completed'     => 60,
        'recent_failed' => 10080,
        'failed'        => 10080,
        'monitored'     => 10080,
    ],

    'silenced' => [],

    'metrics' => [
        'trim_snapshots' => [
            'job'   => 24,
            'queue' => 24,
        ],
    ],

    'fast_termination' => false,

    'memory_limit' => 64,

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue'      => ['default'],
            'balance'    => 'auto',
            'maxProcesses' => 1,
            'maxTime'      => 0,
            'maxJobs'      => 0,
            'memory'       => 128,
            'tries'        => 1,
            'timeout'      => 60,
            'nice'         => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-notifications' => [
                'connection'   => 'redis',
                'queue'        => ['notifications'],
                'balance'      => 'auto',
                'processes'    => 3,
                'tries'        => 3,
                'timeout'      => 90,
            ],
            'supervisor-kafka' => [
                'connection'   => 'redis',
                'queue'        => ['kafka'],
                'balance'      => 'simple',
                'processes'    => 2,
                'tries'        => 3,
                'timeout'      => 30,
            ],
            'supervisor-default' => [
                'connection'   => 'redis',
                'queue'        => ['default'],
                'balance'      => 'simple',
                'processes'    => 2,
                'tries'        => 1,
                'timeout'      => 60,
            ],

            /*
             * Deliberately one process. The OpenAI account is rate limited, and
             * parallel workers would spend the run budget on 429 retries instead
             * of on analysis. The timeout allows for a slow completion plus the
             * job's own backoff.
             */
            'supervisor-ai' => [
                'connection'   => 'redis',
                'queue'        => ['ai'],
                'balance'      => 'simple',
                'processes'    => 1,
                'tries'        => 3,
                'timeout'      => 120,
            ],
        ],

        'local' => [
            'supervisor-local' => [
                'connection'   => 'redis',
                'queue'        => ['default', 'notifications', 'kafka', 'ai'],
                'balance'      => 'simple',
                'processes'    => 3,
                'tries'        => 3,
                'timeout'      => 60,
            ],
        ],
    ],
];
