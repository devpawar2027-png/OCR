<?php
/**
 * Application Configuration & Database Connection
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

/**
 * Safely parse a .env file and populate environment variables
 */
function loadEnv(string $path): void {
    if (!file_exists($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_contains($line, '=')) {
            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            // Strip enclosing quotes if present
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }

            if (!isset($_SERVER[$name]) && !isset($_ENV[$name])) {
                putenv("{$name}={$value}");
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }
}

// Load .env from project root
loadEnv(dirname(__DIR__) . '/.env');

/**
 * Get configuration value with fallback
 */
function getAppConfig(string $key, mixed $default = null): mixed {
    $val = getenv($key);
    if ($val === false || $val === '') {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
    return $val;
}

/**
 * Get PDO Database Connection (MySQL)
 */
function getDbConnection(): ?PDO {
    static $pdo = null;
    static $connectionAttempted = false;

    if ($pdo !== null) {
        return $pdo;
    }

    if ($connectionAttempted) {
        return null;
    }

    $host = getAppConfig('DB_HOST', '127.0.0.1');
    $port = (int)getAppConfig('DB_PORT', 3306);
    $dbname = getAppConfig('DB_NAME', 'land_record_generator');
    $username = getAppConfig('DB_USER', 'root');
    $password = getAppConfig('DB_PASS', '');

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    $connectionAttempted = true;

    try {
        $pdo = new PDO($dsn, (string)$username, (string)$password, $options);
        
        // Ensure the extracted_documents table exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS `extracted_documents` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `filename` VARCHAR(255) NOT NULL,
            `file_path` VARCHAR(255) NOT NULL,
            `file_size` INT UNSIGNED NOT NULL,
            `file_type` VARCHAR(100) NOT NULL,
            `document_type` VARCHAR(150) NULL DEFAULT 'unknown',
            `language` VARCHAR(100) NULL DEFAULT 'English',
            `pages_count` INT UNSIGNED NOT NULL DEFAULT 1,
            `extracted_json` LONGTEXT NOT NULL,
            `edited_json` LONGTEXT NULL DEFAULT NULL,
            `raw_text` LONGTEXT NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_document_type` (`document_type`),
            INDEX `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection notice: " . $e->getMessage());
        return null;
    }
}
