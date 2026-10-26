<?php
/**
 * API: Document Data Export Endpoint
 * Exports current dynamic form data as JSON, CSV, or TXT with complete UTF-8/Gujarati support.
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/Validator.php';

startSecureSession();

$recordId = filter_var($_GET['record_id'] ?? $_POST['record_id'] ?? $_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
$format = strtolower(trim((string)($_GET['format'] ?? $_POST['format'] ?? 'json')));
$dataParam = $_POST['data'] ?? $_GET['data'] ?? null;

$data = null;
$filename = 'document_export';

// 1. Resolve data from direct parameter if provided
if ($dataParam) {
    if (is_string($dataParam)) {
        $decoded = json_decode($dataParam, true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    } elseif (is_array($dataParam)) {
        $data = $dataParam;
    }
}

// 2. Or load from database / storage by record ID
if (!$data && $recordId && $recordId > 0) {
    $pdo = getDbConnection();
    $rec = null;
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT * FROM extracted_documents WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $recordId]);
        $rec = $stmt->fetch();
    }

    if (!$rec) {
        $recFile = dirname(__DIR__) . "/storage/records/record_{$recordId}.json";
        if (file_exists($recFile)) {
            $rec = json_decode((string)file_get_contents($recFile), true);
        }
    }

    if ($rec) {
        $filename = pathinfo($rec['filename'], PATHINFO_FILENAME);
        // Prefer edited_json if available, otherwise extracted_json
        $rawJson = !empty($rec['edited_json']) ? $rec['edited_json'] : $rec['extracted_json'];
        if (is_string($rawJson)) {
            $data = json_decode($rawJson, true);
        } elseif (is_array($rawJson)) {
            $data = $rawJson;
        }
    }
}

if (!$data) {
    http_response_code(404);
    echo "Document data not found for export.";
    exit;
}

$validator = new Validator();
$normalized = $validator->validateAndNormalize($data);

// 3. Export formatting
switch ($format) {
    case 'csv':
        $exportFilename = sanitizeFilename($filename) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $exportFilename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // Write UTF-8 BOM so Microsoft Excel renders Gujarati Unicode accurately
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        // Meta info header
        fputcsv($out, ['Document Type', $normalized['document_type']]);
        fputcsv($out, ['Languages', implode(', ', $normalized['language'])]);
        fputcsv($out, ['Pages', $normalized['pages']]);
        fputcsv($out, []); // Blank separator

        // Sections & Fields
        fputcsv($out, ['Section', 'Field Label', 'Field Value', 'Type', 'Page', 'Confidence', 'Verification Required', 'Original OCR Text']);
        foreach ($normalized['sections'] as $sec) {
            foreach ($sec['fields'] as $fld) {
                fputcsv($out, [
                    $sec['title'],
                    $fld['label'],
                    $fld['value'],
                    $fld['type'],
                    $fld['page'],
                    $fld['confidence'],
                    $fld['verification_required'] ? 'YES' : 'NO',
                    $fld['source_text'],
                ]);
            }
        }

        // Tables
        if (!empty($normalized['tables'])) {
            foreach ($normalized['tables'] as $tbl) {
                fputcsv($out, []);
                fputcsv($out, ['[TABLE]', $tbl['title'], 'Page', $tbl['page']]);
                if (!empty($tbl['columns'])) {
                    fputcsv($out, $tbl['columns']);
                }
                foreach ($tbl['rows'] as $row) {
                    $rowValues = [];
                    foreach ($tbl['columns'] as $col) {
                        $rowValues[] = $row[$col] ?? '';
                    }
                    fputcsv($out, $rowValues);
                }
            }
        }

        fclose($out);
        exit;

    case 'txt':
        $exportFilename = sanitizeFilename($filename) . '.txt';
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $exportFilename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo "DOCUMENT EXTRACTION REPORT\n";
        echo "=====================================================\n";
        echo "Document Type : " . $normalized['document_type'] . "\n";
        echo "Languages     : " . implode(', ', $normalized['language']) . "\n";
        echo "Total Pages   : " . $normalized['pages'] . "\n";
        echo "=====================================================\n\n";

        foreach ($normalized['sections'] as $sec) {
            echo "--- " . strtoupper($sec['title']) . " ---\n";
            foreach ($sec['fields'] as $fld) {
                $verif = $fld['verification_required'] ? " [VERIFICATION REQUIRED]" : "";
                echo sprintf("  %-25s : %s%s\n", $fld['label'], $fld['value'], $verif);
            }
            echo "\n";
        }

        if (!empty($normalized['tables'])) {
            foreach ($normalized['tables'] as $tbl) {
                echo "=== TABLE: " . $tbl['title'] . " (Page " . $tbl['page'] . ") ===\n";
                echo implode(" | ", $tbl['columns']) . "\n";
                echo str_repeat("-", 60) . "\n";
                foreach ($tbl['rows'] as $row) {
                    $vals = [];
                    foreach ($tbl['columns'] as $col) {
                        $vals[] = $row[$col] ?? '';
                    }
                    echo implode(" | ", $vals) . "\n";
                }
                echo "\n";
            }
        }
        exit;

    case 'json':
    default:
        $exportFilename = sanitizeFilename($filename) . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $exportFilename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
}
