<?php
// Override with environment variables or an untracked config/database.local.php file.
$config = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'socket' => getenv('DB_SOCKET') ?: (file_exists('/Applications/MAMP/tmp/mysql/mysql.sock') ? '/Applications/MAMP/tmp/mysql/mysql.sock' : ''),
    'database' => 'personal_local_work',
    'username' => getenv('DB_USER') ?: '',
    'password' => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '',
];
$local = __DIR__ . '/database.local.php';
if (is_file($local)) $config = array_replace($config, require $local);
return $config;
