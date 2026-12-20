<?php
declare(strict_types=1);

$host = getenv('TZEVAOT_MYSQL_HOST') ?: '127.0.0.1';
$port = (int)(getenv('TZEVAOT_MYSQL_PORT') ?: 3306);
$database = getenv('TZEVAOT_MYSQL_DATABASE') ?: 'tzevaot_v5';
$user = getenv('TZEVAOT_MYSQL_USER') ?: 'root';
$password = getenv('TZEVAOT_MYSQL_PASSWORD') ?: '';

return [
    'host' => $host,
    'port' => $port,
    'database' => $database,
    'user' => $user,
    'password' => $password,
    'db_host' => $host,
    'db_port' => $port,
    'db_name' => getenv('TZEVAOT_CATALOGUE_DATABASE') ?: $database,
    'db_user' => $user,
    'db_password' => $password,
    'demo_when_unavailable' => getenv('TZEVAOT_CATALOGUE_DEMO') === '1',
];
