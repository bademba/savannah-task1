<?php
declare(strict_types=1);

function loadEnv(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException('Missing .env file. Copy .env.example to .env and configure the database.');
    }
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $values[trim($key)] = trim(trim($value), "\"'");
    }
    return $values;
}

function db(bool $withoutDatabase = false): PDO
{
    static $connection = null;
    if ($connection instanceof PDO && !$withoutDatabase) return $connection;
    $env = loadEnv(__DIR__ . '/.env');
    foreach (['dbhost', 'dbport', 'dbpwd'] as $key) {
        if (!array_key_exists($key, $env)) throw new RuntimeException("Missing {$key} in .env.");
    }
    $database = $withoutDatabase ? '' : ($env['dbname'] ?? '');
    $dsn = 'mysql:host=' . $env['dbhost'] . ';port=' . $env['dbport'] . ($database !== '' ? ';dbname=' . $database : '') . ';charset=utf8mb4';
    $user = $env['dbuser'] ?? 'root';
    $pdo = new PDO($dsn, $user, $env['dbpwd'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (!$withoutDatabase) $connection = $pdo;
    return $pdo;
}
