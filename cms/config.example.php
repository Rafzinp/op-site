<?php
// Copy to config.php on the server, outside the web root. Never commit config.php.
return [
    'db' => ['dsn' => 'mysql:host=localhost;dbname=oslopack;charset=utf8mb4', 'user' => '', 'password' => ''],
    'app' => [
        'url' => 'https://www.example.com',          // no trailing slash
        'storage' => __DIR__ . '/storage',           // private
        'public' => __DIR__ . '/public',             // the web root
        'key' => '',                                  // 40+ random characters
        'setup_token' => '',                          // only if there is no SSH; clear after setup
    ],
    // driver "file" writes mail to storage/mail instead of sending it
    'mail' => ['driver' => 'file', 'host' => '', 'port' => 587, 'user' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'oslopack'],
];
