<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $pdo = db();
    $sql = file_get_contents(__DIR__ . '/../migrations/001_create_schema.sql');
    if ($sql === false) throw new RuntimeException('Could not read migration file.');
    $pdo->exec($sql);
    echo "Database schema is ready.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration failed: ' . $error->getMessage() . "\n");
    exit(1);
}
