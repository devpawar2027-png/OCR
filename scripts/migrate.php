<?php
/**
 * Database Migration Script
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

try {
    $pdo = getDbConnection();
    $sql = file_get_contents(dirname(__DIR__) . '/database.sql');
    $pdo->exec($sql);
    echo "Database migrated successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
