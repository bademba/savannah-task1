<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

try {
    $pdo = db();
    $pdo->beginTransaction();
    $roles = [
        ['Admin', 'Full administrative access.'],
        ['User', 'Can manage own account and tickets.'],
        ['Read-only', 'Can view accessible records.'],
    ];
    $insertRole = $pdo->prepare('INSERT INTO roles (name, description) VALUES (?, ?) ON DUPLICATE KEY UPDATE description = VALUES(description)');
    foreach ($roles as $role) $insertRole->execute($role);
    $roleId = $pdo->query("SELECT id FROM roles WHERE name='Admin'")->fetchColumn();
    $stmt = $pdo->prepare('INSERT INTO users (first_name,last_name,email,password_hash,role_id) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE first_name=VALUES(first_name), last_name=VALUES(last_name), password_hash=VALUES(password_hash), role_id=VALUES(role_id)');
    $stmt->execute(['Brian', 'Ademba', 'brian.ademba@gmail.com', password_hash('122333344@1111', PASSWORD_BCRYPT), $roleId]);
    $pdo->commit();
    echo "Seed complete. Admin account: brian.ademba@gmail.com\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Seeding failed: ' . $error->getMessage() . "\n");
    exit(1);
}
