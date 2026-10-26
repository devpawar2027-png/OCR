<?php
/**
 * API: Save User-Edited Extraction Results
 * Validates edited dynamic form schema and persists edits safely without
 * overwriting original raw OCR text.
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/Validator.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed. Only POST is accepted.'], 405);
}

if (!checkRateLimit('save', 120, 60)) {
    jsonResponse(['success' => false, 'message' => 'Too many requests. Please wait before saving again.'], 429);
}

// Support JSON input or form POST
$input = $_POST;
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    $rawInput = file_get_contents('php://input');
    $decoded = json_decode((string)$rawInput, true);
    if (is_array($decoded)) {
        $input = array_merge($input, $decoded);
    }
}

// CSRF check
$csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!empty($_SESSION['csrf_token']) && !validateCsrfToken($csrfToken)) {
    jsonResponse(['success' => false, 'message' => 'Security token invalid or expired. Please refresh the page.'], 403);
}

$recordId = filter_var($input['record_id'] ?? null, FILTER_VALIDATE_INT);
if (!$recordId || $recordId <= 0) {
    jsonResponse(['success' => false, 'message' => 'Missing or invalid record ID.'], 400);
}

$data = $input['data'] ?? null;
if (!$data) {
    jsonResponse(['success' => false, 'message' => 'No form data provided to save.'], 400);
}

try {
    // Validate schema
    $validator = new Validator();
    $normalized = $validator->validateAndNormalize($data);
    $editedJson = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $pdo = getDbConnection();
    $recordsDir = dirname(__DIR__) . '/storage/records';
    $updatedAt = date('Y-m-d H:i:s');

    if ($pdo) {
        $stmt = $pdo->prepare("UPDATE extracted_documents SET 
            edited_json = :edited_json,
            updated_at = CURRENT_TIMESTAMP
            WHERE id = :id");
        $stmt->execute([
            'edited_json' => $editedJson,
            'id'          => $recordId,
        ]);

        if ($stmt->rowCount() === 0) {
            // Verify record exists
            $check = $pdo->prepare("SELECT id FROM extracted_documents WHERE id = :id LIMIT 1");
            $check->execute(['id' => $recordId]);
            if (!$check->fetch()) {
                jsonResponse(['success' => false, 'message' => "Record #{$recordId} does not exist."], 404);
            }
        }
    } else {
        $recFile = $recordsDir . "/record_{$recordId}.json";
        if (!file_exists($recFile)) {
            jsonResponse(['success' => false, 'message' => "Record #{$recordId} does not exist."], 404);
        }
        $existing = json_decode((string)file_get_contents($recFile), true) ?: [];
        $existing['edited_json'] = $editedJson;
        $existing['updated_at'] = $updatedAt;
        file_put_contents($recFile, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    jsonResponse([
        'success'    => true,
        'message'    => 'Changes saved successfully.',
        'record_id'  => $recordId,
        'updated_at' => $updatedAt,
        'data'       => $normalized,
    ]);
} catch (Throwable $e) {
    error_log("Save error: " . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Failed to save changes: ' . $e->getMessage()
    ], 500);
}
