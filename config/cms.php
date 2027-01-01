<?php

return [
    'embedded_apps_pilot' => env('CMS_EMBEDDED_APPS_PILOT', false),
    'install' => [
        'guard_enabled' => env('CMS_INSTALL_GUARD_ENABLED', env('APP_ENV') !== 'testing'),
        'environment_path' => env('CMS_INSTALL_ENV_PATH', base_path('.env')),
        'environment_example_path' => env('CMS_INSTALL_ENV_EXAMPLE_PATH', base_path('.env.example')),
        'storage_link_enabled' => env('CMS_INSTALL_STORAGE_LINK_ENABLED', env('APP_ENV') !== 'testing'),
        'git_protection' => [
            'disabled_push_url' => env('CMS_INSTALL_DISABLED_PUSH_URL', 'DISABLED'),
            'timeout_seconds' => env('CMS_INSTALL_GIT_PROTECTION_TIMEOUT_SECONDS', 15),
            'canonical_upstream_urls' => [
                'git@github.com:fklavyenet/webblocks-cms.git',
                'ssh://git@github.com/fklavyenet/webblocks-cms.git',
                'https://github.com/fklavyenet/webblocks-cms.git',
            ],
        ],
    ],
    'internal_api' => [
        'rate_limit_per_minute' => (int) env('CMS_INTERNAL_API_RATE_LIMIT_PER_MINUTE', 120),
        'ip_rate_limit_per_minute' => (int) env('CMS_INTERNAL_API_IP_RATE_LIMIT_PER_MINUTE', 300),
    ],
    'extensions_search' => [
        'site' => env('CMS_EXTENSIONS_SEARCH_SITE'),
        'secret' => env('CMS_EXTENSIONS_SEARCH_SECRET'),
        'read_index' => env('CMS_EXTENSIONS_SEARCH_READ_INDEX', false),
    ],
    'public_rate_limits' => [
        'pages_per_minute' => (int) env('CMS_PUBLIC_PAGES_PER_MINUTE', 120),
        'pages_per_hour' => (int) env('CMS_PUBLIC_PAGES_PER_HOUR', 1800),
        'search_per_minute' => (int) env('CMS_PUBLIC_SEARCH_PER_MINUTE', 30),
        'search_per_hour' => (int) env('CMS_PUBLIC_SEARCH_PER_HOUR', 300),
    ],
    'multisite' => [
        'unknown_host_fallback' => env('CMS_MULTISITE_UNKNOWN_HOST_FALLBACK', env('APP_ENV', 'production') !== 'production'),
    ],
    'backup' => [
        'execution' => env('CMS_BACKUP_EXECUTION', 'auto'),
        'dump_timeout_seconds' => env('CMS_BACKUP_DUMP_TIMEOUT_SECONDS', 600),
        'restore_timeout_seconds' => env('CMS_BACKUP_RESTORE_TIMEOUT_SECONDS', 300),
        'stale_after_minutes' => env('CMS_BACKUP_STALE_AFTER_MINUTES', 10),
    ],
    'database' => [
        'allow_destructive_commands' => env('WEBBLOCKS_ALLOW_DESTRUCTIVE_DB_COMMANDS', false),
    ],
    'visitor_reports' => [
        'cleanup_enabled' => env('CMS_VISITOR_CLEANUP_ENABLED', true),
        'detail_retention_days' => env('CMS_VISITOR_DETAIL_RETENTION_DAYS', 90),
        'total_retention_days' => env('CMS_VISITOR_TOTAL_RETENTION_DAYS', 400),
        'enabled' => env('CMS_VISITOR_REPORTS_ENABLED', true),
        'utm_enabled' => env('CMS_VISITOR_UTM_ENABLED', true),
        'consent_banner_enabled' => env('CMS_VISITOR_CONSENT_BANNER_ENABLED', env('CMS_VISITOR_REPORTS_ENABLED', true)),
        'consent_cookie_name' => env('CMS_VISITOR_CONSENT_COOKIE_NAME', 'webblocks_visitor_consent'),
        'consent_cookie_lifetime_days' => env('CMS_VISITOR_CONSENT_COOKIE_LIFETIME_DAYS', 180),
        'ignored_user_agents' => [
            'bot',
            'crawler',
            'spider',
            'slurp',
            'bingpreview',
            'facebookexternalhit',
            'google-inspectiontool',
            'googleother',
            'uptime',
            'monitoring',
            'curl/',
            'wget/',
        ],
    ],
];
