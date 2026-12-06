<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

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
