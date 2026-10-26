<?php
/**
 * API: Document Upload & Dynamic Extraction Endpoint
 * Accepts PDF, PNG, JPG, JPEG files, performs layout-aware extraction and OCR,
 * and dynamically reconstructs the document form schema.
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/DocumentExtractor.php';
require_once dirname(__DIR__) . '/includes/DynamicFormBuilder.php';
require_once dirname(__DIR__) . '/includes/Validator.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed. Only POST is accepted.'], 405);
}

// Rate Limiting check
if (!checkRateLimit('extract', 60, 60)) {
    jsonResponse(['success' => false, 'message' => 'Rate limit exceeded. Please wait a moment before trying again.'], 429);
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

// CSRF Token validation (if session CSRF token exists)
$csrfToken = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!empty($_SESSION['csrf_token']) && !validateCsrfToken($csrfToken)) {
    // Only enforce if CSRF token is in session
    jsonResponse(['success' => false, 'message' => 'Security token invalid or expired. Please refresh the page.'], 403);
}

$uploadDir = realpath(dirname(__DIR__) . '/storage/uploads');
if (!$uploadDir || !is_dir($uploadDir)) {
    @mkdir(dirname(__DIR__) . '/storage/uploads', 0777, true);
    $uploadDir = realpath(dirname(__DIR__) . '/storage/uploads');
}

$recordsDir = dirname(__DIR__) . '/storage/records';
if (!is_dir($recordsDir)) {
    @mkdir($recordsDir, 0777, true);
}

$uploadedFile = $_FILES['document'] ?? $_FILES['file'] ?? null;
$recordId = filter_var($input['record_id'] ?? null, FILTER_VALIDATE_INT);
$forceReextract = !empty($input['force_reextract']);

$targetPage = null;
if (isset($input['page'])) {
    $rawPage = is_array($input['page']) ? implode(',', $input['page']) : trim((string)$input['page']);
    if (strtolower($rawPage) === 'all' || $rawPage === '') {
        $targetPage = 'all';
    } else {
        $targetPage = $rawPage;
    }
}

$originalName = 'document';
$storedFilename = '';
$filePath = '';
$mimeType = '';
$fileSize = 0;

try {
    // 1. Handle new file upload
    if ($uploadedFile && is_array($uploadedFile) && !empty($uploadedFile['tmp_name'])) {
        if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
            $errMessages = [
                UPLOAD_ERR_INI_SIZE   => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
                UPLOAD_ERR_FORM_SIZE  => 'The uploaded file exceeds the MAX_FILE_SIZE directive specified in the HTML form.',
                UPLOAD_ERR_PARTIAL    => 'The uploaded file was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder on server.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            ];
            $msg = $errMessages[$uploadedFile['error']] ?? 'Unknown file upload error.';
            jsonResponse(['success' => false, 'message' => $msg], 400);
        }

        $tmpPath = $uploadedFile['tmp_name'];
        $originalName = sanitizeFilename($uploadedFile['name'] ?? 'document');
        $fileSize = filesize($tmpPath);

        $maxSize = (int)getAppConfig('MAX_UPLOAD_SIZE', 26214400); // 25MB default
        if ($fileSize <= 0 || $fileSize > $maxSize) {
            jsonResponse(['success' => false, 'message' => "File size must be between 1 byte and " . formatFileSize($maxSize)], 400);
        }

        // Server-side MIME inspection
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = (string)finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!isAllowedMimeType($mimeType)) {
            jsonResponse([
                'success' => false,
                'message' => "Unsupported file type: '{$mimeType}'. Only PDF, PNG, JPG, and JPEG files are supported."
            ], 415);
        }

        // Generate safe randomized server-side filename
        $ext = match ($mimeType) {
            'application/pdf' => 'pdf',
            'image/png'       => 'png',
            default           => 'jpeg',
        };
        $storedFilename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $uploadDir . '/' . $storedFilename;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            // Fallback for CLI / direct copies
            if (!copy($tmpPath, $destPath)) {
                jsonResponse(['success' => false, 'message' => 'Failed to store uploaded file on server.'], 500);
            }
        }

        $filePath = $destPath;
    } elseif ($recordId && $recordId > 0) {
        // Re-extract from previously stored record
        $pdo = getDbConnection();
        $rec = null;
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT * FROM extracted_documents WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $recordId]);
            $rec = $stmt->fetch();
        }

        if (!$rec && file_exists($recordsDir . "/record_{$recordId}.json")) {
            $rec = json_decode((string)file_get_contents($recordsDir . "/record_{$recordId}.json"), true);
        }

        if (!$rec) {
            jsonResponse(['success' => false, 'message' => "Record #{$recordId} not found."], 404);
        }

        $storedFilename = $rec['file_path'];
        $filePath = realpath($uploadDir . '/' . $storedFilename);
        $originalName = $rec['filename'];
        $mimeType = $rec['file_type'];
        $fileSize = (int)$rec['file_size'];

        if (!$filePath || !file_exists($filePath)) {
            jsonResponse(['success' => false, 'message' => 'Stored file missing from server.'], 404);
        }
    } else {
        jsonResponse(['success' => false, 'message' => 'Please select a PDF or image file to upload.'], 400);
    }

    // 2. Perform Layout Extraction and OCR
    $extractor = new DocumentExtractor();
    $extractionResult = $extractor->extract($filePath, $mimeType, $targetPage);

    // 3. Dynamic Form Schema Generation
    $validator = new Validator();
    $builder = new DynamicFormBuilder($validator);
    $dynamicSchema = $builder->build($extractionResult, $originalName);

    $rawText = $extractionResult['full_text'] ?? '';
    $docType = $dynamicSchema['document_type'] ?? 'unknown';
    $langStr = implode(', ', $dynamicSchema['language'] ?? ['English']);
    $totalPages = (int)($extractionResult['total_pages'] ?? ($dynamicSchema['total_pages'] ?? ($dynamicSchema['pages'] ?? 1)));
    $extractedPage = $dynamicSchema['page_number'] ?? ($targetPage ?: 'all');
    $requestedPages = $dynamicSchema['requested_pages'] ?? ($extractionResult['requested_pages'] ?? []);
    $jsonEncoded = json_encode($dynamicSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // 4. Persistence to MySQL or fallback JSON store
    $pdo = getDbConnection();
    if ($pdo) {
        if ($recordId && $recordId > 0) {
            // Update extracted_json and raw_text if full document was processed
            if ($targetPage === null || $targetPage === 'all') {
                $stmt = $pdo->prepare("UPDATE extracted_documents SET 
                    document_type = :doc_type,
                    language = :lang,
                    pages_count = :pages,
                    extracted_json = :json,
                    raw_text = :raw_text,
                    updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id");
                $stmt->execute([
                    'doc_type' => $docType,
                    'lang'     => $langStr,
                    'pages'    => $totalPages,
                    'json'     => $jsonEncoded,
                    'raw_text' => $rawText,
                    'id'       => $recordId,
                ]);
            }
        } else {
            $stmt = $pdo->prepare("INSERT INTO extracted_documents 
                (filename, file_path, file_size, file_type, document_type, language, pages_count, extracted_json, raw_text)
                VALUES (:fname, :fpath, :fsize, :ftype, :doc_type, :lang, :pages, :json, :raw_text)");
            $stmt->execute([
                'fname'    => $originalName,
                'fpath'    => $storedFilename,
                'fsize'    => $fileSize,
                'ftype'    => $mimeType,
                'doc_type' => $docType,
                'lang'     => $langStr,
                'pages'    => $totalPages,
                'json'     => $jsonEncoded,
                'raw_text' => $rawText,
            ]);
            $recordId = (int)$pdo->lastInsertId();
        }
    } else {
        // Flat file fallback storage
        if (!$recordId) {
            $recordId = time() + random_int(100, 999);
        }
        $recFile = $recordsDir . "/record_{$recordId}.json";
        $existing = file_exists($recFile) ? (json_decode((string)file_get_contents($recFile), true) ?: []) : [];

        $recordData = [
            'id'             => $recordId,
            'filename'       => $originalName,
            'file_path'      => $storedFilename,
            'file_size'      => $fileSize,
            'file_type'      => $mimeType,
            'document_type'  => $docType,
            'language'       => $langStr,
            'pages_count'    => $totalPages,
            'extracted_json' => ($targetPage === null || $targetPage === 'all') ? $jsonEncoded : ($existing['extracted_json'] ?? $jsonEncoded),
            'edited_json'    => $existing['edited_json'] ?? null,
            'raw_text'       => ($targetPage === null || $targetPage === 'all') ? $rawText : ($existing['raw_text'] ?? $rawText),
            'created_at'     => $existing['created_at'] ?? date('Y-m-d H:i:s'),
            'updated_at'     => date('Y-m-d H:i:s'),
        ];
        file_put_contents($recFile, json_encode($recordData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    $isPdf = ($mimeType === 'application/pdf');

    // 5. Return JSON payload
    jsonResponse([
        'success'         => true,
        'message'         => 'Document extracted successfully.',
        'record_id'       => $recordId,
        'original_name'   => $originalName,
        'stored_filename' => $storedFilename,
        'file_type'       => $mimeType,
        'file_size'       => $fileSize,
        'is_pdf'          => $isPdf,
        'pages_count'     => $totalPages,
        'total_pages'     => $totalPages,
        'page_number'     => $extractedPage,
        'requested_pages' => $requestedPages,
        'view_url'        => 'api/view-file.php?id=' . $recordId,
        'raw_text'        => $rawText,
        'data'            => $dynamicSchema,
    ]);
} catch (Throwable $e) {
    error_log("Extraction error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
    jsonResponse([
        'success' => false,
        'message' => 'Document extraction failed: ' . $e->getMessage()
    ], 500);
}
