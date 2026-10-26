<?php
/**
 * Safe File Viewer Endpoint
 * Serves reference PDFs and images securely for preview
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

startSecureSession();

$uploadDir = realpath(dirname(__DIR__) . '/storage/uploads');
if (!$uploadDir || !is_dir($uploadDir)) {
    http_response_code(500);
    exit('Storage directory unconfigured.');
}

$filePath = null;
$mimeType = null;
$originalName = 'document';

// Fetch by record ID if provided
$recordId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($recordId && $recordId > 0) {
    $pdo = getDbConnection();
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT * FROM extracted_documents WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $recordId]);
        $rec = $stmt->fetch();
        if ($rec) {
            $filePath = realpath($uploadDir . '/' . $rec['file_path']);
            $mimeType = $rec['file_type'];
            $originalName = $rec['filename'];
        }
    }

    // Check JSON fallback
    if (!$filePath) {
        $jsonRec = dirname(__DIR__) . "/storage/records/record_{$recordId}.json";
        if (file_exists($jsonRec)) {
            $data = json_decode((string)file_get_contents($jsonRec), true);
            if (!empty($data['file_path'])) {
                $filePath = realpath($uploadDir . '/' . $data['file_path']);
                $mimeType = $data['file_type'] ?? null;
                $originalName = $data['filename'] ?? 'document';
            }
        }
    }
}

// Alternatively, fetch by sanitized filename parameter
if (!$filePath && !empty($_GET['file'])) {
    $safeFile = basename((string)$_GET['file']);
    $candidate = realpath($uploadDir . '/' . $safeFile);
    if ($candidate && file_exists($candidate)) {
        $filePath = $candidate;
    }
}

// Strict path traversal and existence check
if (!$filePath || !str_starts_with($filePath, $uploadDir) || !file_exists($filePath)) {
    http_response_code(404);
    exit('Document file not found.');
}

if (!$mimeType) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $filePath);
    finfo_close($finfo);
}

if (!isAllowedMimeType((string)$mimeType)) {
    http_response_code(403);
    exit('Forbidden file type.');
}

// Stream file with inline disposition
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="' . addslashes(sanitizeFilename($originalName)) . '"');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($filePath);
exit;
