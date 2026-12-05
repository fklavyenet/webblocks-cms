<?php

return [
    'catalog' => [
        'private_development_origin' => env('WEBBLOCKS_PRIVATE_CATALOG_DEVELOPMENT_ORIGIN'),
        'base_url' => env('WEBBLOCKS_PLUGIN_CATALOG_BASE_URL'),
        'extensions_base_url' => env('WEBBLOCKS_EXTENSIONS_CATALOG_BASE_URL'),
        'timeout_seconds' => env('WEBBLOCKS_PLUGIN_CATALOG_TIMEOUT_SECONDS', 5),
        'connect_timeout_seconds' => env('WEBBLOCKS_PLUGIN_CATALOG_CONNECT_TIMEOUT_SECONDS', 3),
    ],

    'enabled' => [
    ],

    'install' => [
        'root' => env('WEBBLOCKS_PLUGIN_INSTALL_ROOT'),
        'database_timeout_seconds' => 120,
        'boot_timeout_seconds' => 30,
    ],

    'public_routes' => [
        'rate_limit_per_minute' => env('WEBBLOCKS_PLUGIN_PUBLIC_ROUTE_RATE_LIMIT', 60),
    ],
];
