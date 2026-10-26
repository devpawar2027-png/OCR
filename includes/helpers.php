<?php
/**
 * Application Helper Functions
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

/**
 * Start session securely
 */
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        $params = session_get_cookie_params();
        session_set_cookie_params([
            'lifetime' => 86400,
            'path'     => $params['path'] ?? '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    } elseif (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
}

/**
 * Generate or get CSRF token
 */
function getCsrfToken(): string {
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validateCsrfToken(?string $token): bool {
    startSecureSession();
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Escape HTML output securely
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Send JSON response and exit
 */
function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Human readable file size
 */
function formatFileSize(int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

/**
 * Sanitize filename to prevent directory traversal
 */
function sanitizeFilename(string $filename): string {
    $filename = basename($filename);
    $filename = preg_replace('/[^\p{L}\p{N}\.\-_ ]/u', '_', $filename);
    return trim((string)$filename) ?: 'document';
}

/**
 * Allowed MIME types for uploaded documents
 */
function isAllowedMimeType(string $mime): bool {
    $allowed = [
        'application/pdf',
        'image/png',
        'image/jpeg',
        'image/pjpeg',
        'image/jpg',
    ];
    return in_array(strtolower($mime), $allowed, true);
}

/**
 * Simple session/IP-based rate limiter
 */
function checkRateLimit(string $action = 'api', int $maxAttempts = 60, int $decaySeconds = 60): bool {
    startSecureSession();
    $now = time();
    $key = 'rate_' . $action;
    
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 1, 'reset' => $now + $decaySeconds];
        return true;
    }
    
    if ($now > $_SESSION[$key]['reset']) {
        $_SESSION[$key] = ['count' => 1, 'reset' => $now + $decaySeconds];
        return true;
    }
    
    $_SESSION[$key]['count']++;
    return $_SESSION[$key]['count'] <= $maxAttempts;
}
