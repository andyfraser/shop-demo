<?php
/**
 * Demoshop Configuration Example
 * 
 * Rename this file to config.php and update the values.
 */

return [
    'db' => [
        'driver'   => 'sqlite', // 'sqlite' or 'mysql'
        
        // MySQL settings
        'host'     => '127.0.0.1',
        'dbname'   => 'shop_demo',
        'user'     => 'root',
        'pass'     => '',
        'charset'  => 'utf8mb4',
        
        // SQLite settings
        'path'     => __DIR__ . '/../shop.db',
    ],
    
    // Site settings
    'site' => [
        'base_url' => '',
    ],
    
    // Application settings
    'app' => [
        'debug' => false,
        'log_path' => __DIR__ . '/../logs/app.log',
        'error_log_path' => __DIR__ . '/../logs/error.log',
        'log_retention_days' => 30,
        'server_port' => 8000,
    ],

    // API settings (restrict allowed_cors_origins in production)
    'api' => [
        'allowed_cors_origins' => ['*'],
    ],
];
