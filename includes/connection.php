<?php
declare(strict_types=1);

function tzevaot_connection(bool $server = false, bool $catalogue = false): PDO
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $dsn = getenv('TZEVAOT_POSTGRES_DSN');
    if ($dsn !== false && $dsn !== '') {
        static $pdo;
        if ($pdo === null) {
            $connection = new PDO($dsn, getenv('TZEVAOT_POSTGRES_USER') ?: '', getenv('TZEVAOT_POSTGRES_PASSWORD') ?: '', $options);
            $connection->exec('SET search_path TO tzevaot, pg_catalog');
            $pdo = $connection;
        }
        return $pdo;
    }

    $config = require __DIR__ . '/../config.php';
    $database = $catalogue ? $config['db_name'] : $config['database'];
    $dsn = 'mysql:host=' . $config['host'] . ';port=' . $config['port']
        . ($server ? '' : ';dbname=' . $database) . ';charset=utf8mb4';
    return new PDO($dsn, $config['user'], $config['password'], $options);
}

function tzevaot_is_postgres(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
}
