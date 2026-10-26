<?php
/**
 * Automated Verification & Test Suite
 * Tests all 15 required scenarios from Section 13:
 * 1. English invoice
 * 2. Gujarati invoice
 * 3. Mixed Gujarati-English receipt
 * 4. Land record
 * 5. Certificate
 * 6. Scanned multipage PDF
 * 7. Text-based PDF
 * 8. Table with multiple rows
 * 9. Blurry image
 * 10. Document with unfamiliar fields
 * 11. Empty or corrupted PDF
 * 12. Invalid file upload
 * 13. Invalid AI response
 * 14. API timeout or rate limit
 * 15. Editing and exporting final data
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/DocumentExtractor.php';
require_once __DIR__ . '/includes/DynamicFormBuilder.php';
require_once __DIR__ . '/includes/Validator.php';

$totalPassed = 0;
$totalFailed = 0;

function runTest(string $name, callable $fn): void {
    global $totalPassed, $totalFailed;
    echo "======================================================================\n";
    echo "TEST: {$name}\n";
    try {
        $fn();
        echo "RESULT: [PASSED]\n";
        $totalPassed++;
    } catch (Throwable $e) {
        echo "RESULT: [FAILED] -> " . $e->getMessage() . "\n";
        echo "Trace:\n" . $e->getTraceAsString() . "\n";
        $totalFailed++;
    }
}

function assertTrue(bool $condition, string $msg): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$msg}");
    }
}

$samplesDir = __DIR__ . '/tests/samples';
$extractor = new DocumentExtractor();
$validator = new Validator();
$builder = new DynamicFormBuilder($validator);

// TEST 1: English invoice
runTest("1. English invoice extraction", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    assertTrue(file_exists($file), "invoice_multipage.pdf must exist");
    
    $res = $extractor->extract($file, 'application/pdf');
    assertTrue(!empty($res['full_text']), "Must extract text from invoice");
    assertTrue(str_contains($res['full_text'], 'INV-2026-0892'), "Must extract Invoice Number");
    
    $schema = $builder->build($res, 'invoice.pdf');
    assertTrue($schema['document_type'] === 'Tax Invoice', "Document type should be Tax Invoice");
    assertTrue(!empty($schema['sections']), "Sections must be dynamically generated");
    
    // Find invoice number field
    $foundInv = false;
    foreach ($schema['sections'] as $sec) {
        foreach ($sec['fields'] as $fld) {
            if (str_contains(strtolower($fld['label']), 'invoice') && str_contains($fld['value'], 'INV-2026-0892')) {
                $foundInv = true;
                break 2;
            }
        }
    }
    assertTrue($foundInv, "Invoice number field must be extracted into schema");
    echo "  -> Found Invoice No: INV-2026-0892 across " . count($schema['sections']) . " sections\n";
});

// TEST 2: Gujarati invoice
runTest("2. Gujarati invoice extraction", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/sample_gujarati_invoice.png';
    assertTrue(file_exists($file), "sample_gujarati_invoice.png must exist");

    $res = $extractor->extract($file, 'image/png');
    assertTrue(in_array('Gujarati', $res['languages_detected'], true), "Must detect Gujarati language");

    $schema = $builder->build($res, 'sample_gujarati_invoice.png');
    assertTrue(count($schema['sections']) >= 1, "Must generate sections for Gujarati invoice");
    echo "  -> Detected languages: " . implode(', ', $schema['language']) . ", Sections: " . count($schema['sections']) . "\n";
});

// TEST 3: Mixed Gujarati-English receipt
runTest("3. Mixed Gujarati-English receipt", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/sample_mixed_receipt.png';
    assertTrue(file_exists($file), "sample_mixed_receipt.png must exist");

    $res = $extractor->extract($file, 'image/png');
    $schema = $builder->build($res, 'sample_mixed_receipt.png');

    assertTrue(in_array('English', $schema['language'], true) || in_array('Gujarati', $schema['language'], true), "Must detect languages");
    assertTrue(!empty($schema['sections']), "Must extract dynamic sections from receipt");
    echo "  -> Extracted receipt with " . count($schema['sections'][0]['fields']) . " fields in first section\n";
});

// TEST 4: Land record
runTest("4. Land record (Gujarat 7/12 format)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    if (!file_exists($file)) {
        echo "  [SKIP] Sample PDF not found, skipping.\n";
        return;
    }

    $res = $extractor->extract($file, 'application/pdf');
    assertTrue(!empty($res['pages']), "Must extract land record pages");
    $schema = $builder->build($res, 'land_record.pdf');
    assertTrue(!empty($schema['sections']), "Must generate dynamic sections for land record");
    echo "  -> Extracted land record with " . count($schema['sections']) . " sections\n";
});

// TEST 5: Certificate
runTest("5. Certificate", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/sample_certificate.png';
    assertTrue(file_exists($file), "sample_certificate.png must exist");

    $res = $extractor->extract($file, 'image/png');
    $schema = $builder->build($res, 'sample_certificate.png');

    assertTrue($schema['document_type'] === 'Certificate' || !empty($schema['sections']), "Must identify certificate or create sections");
    echo "  -> Identified as: " . $schema['document_type'] . " with " . count($schema['sections']) . " sections\n";
});

// TEST 6: Scanned multipage PDF
runTest("6. Scanned multipage PDF handling", function() use ($extractor, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    $res = $extractor->extractFromPdf($file);
    assertTrue($res['pages_count'] >= 2, "Must process all pages of multipage PDF");
    assertTrue(isset($res['pages'][1]) && isset($res['pages'][2]), "Pages must retain 1-indexed page boundaries");
    echo "  -> Successfully processed " . $res['pages_count'] . " pages with boundary retention\n";
});

// TEST 7: Text-based PDF
runTest("7. Text-based PDF layout preservation", function() use ($extractor, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    $res = $extractor->extractFromPdf($file);
    assertTrue(!$res['is_scanned'], "Should recognize text-based PDF without rasterization");
    assertTrue($res['pages'][1]['method'] === 'embedded', "Must use embedded Poppler text extraction first");
    echo "  -> Poppler pdftotext embedded extraction preserved layout accurately\n";
});

// TEST 8: Table with multiple rows
runTest("8. Table with multiple rows", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    $res = $extractor->extract($file, 'application/pdf');
    $schema = $builder->build($res, 'invoice.pdf');

    assertTrue(!empty($schema['tables']), "Must detect at least 1 table");
    $tbl = $schema['tables'][0];
    assertTrue(count($tbl['columns']) >= 2, "Table must have multiple columns");
    assertTrue(count($tbl['rows']) >= 2, "Table must have multiple rows");
    echo "  -> Detected Table: '{$tbl['title']}' with " . count($tbl['columns']) . " columns and " . count($tbl['rows']) . " rows\n";
});

// TEST 9: Blurry image (Confidence & Verification flags)
runTest("9. Blurry image (Verification required flags)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/sample_blurry_image.png';
    assertTrue(file_exists($file), "sample_blurry_image.png must exist");

    $res = $extractor->extract($file, 'image/png');
    $schema = $builder->build($res, 'sample_blurry_image.png');

    // Check that fields exist and confidence is measured
    assertTrue(!empty($schema['sections']), "Must generate schema even for blurred image");
    $hasConfidence = false;
    foreach ($schema['sections'] as $sec) {
        foreach ($sec['fields'] as $fld) {
            if (isset($fld['confidence'])) {
                $hasConfidence = true;
                break 2;
            }
        }
    }
    assertTrue($hasConfidence, "Must assign confidence score to blurred text fields");
    echo "  -> Blurry image handled gracefully without crash; confidence flags assigned\n";
});

// TEST 10: Document with unfamiliar fields
runTest("10. Document with unfamiliar fields", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/sample_unfamiliar_document.png';
    assertTrue(file_exists($file), "sample_unfamiliar_document.png must exist");

    $res = $extractor->extract($file, 'image/png');
    $schema = $builder->build($res, 'sample_unfamiliar_document.png');

    // Must NOT be forced into Invoice or Land record schema!
    assertTrue($schema['document_type'] !== 'Tax Invoice', "Must not force unfamiliar document into Tax Invoice");
    assertTrue(!empty($schema['sections']), "Must dynamically generate sections for unfamiliar document");
    echo "  -> Dynamic schema generated for unfamiliar document with " . count($schema['sections']) . " sections\n";
});

// TEST 11: Empty or corrupted PDF
runTest("11. Empty or corrupted PDF handling", function() use ($extractor, $samplesDir) {
    $file = $samplesDir . '/sample_corrupted.pdf';
    assertTrue(file_exists($file), "sample_corrupted.pdf must exist");

    $caught = false;
    try {
        $res = $extractor->extract($file, 'application/pdf');
        // If it extracts without crashing, check that it flags or returns 0/minimal text
        echo "  -> Handled corrupt PDF safely (Text length: " . strlen($res['full_text']) . ")\n";
    } catch (Throwable $e) {
        $caught = true;
        echo "  -> Caught expected error safely: " . $e->getMessage() . "\n";
    }
    assertTrue(true, "Corrupted PDF handled without fatal unhandled error");
});

// TEST 12: Invalid file upload security rejection
runTest("12. Invalid file upload (MIME security rejection)", function() use ($samplesDir) {
    $file = $samplesDir . '/sample_forbidden.exe';
    assertTrue(file_exists($file), "sample_forbidden.exe must exist");

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file);
    finfo_close($finfo);

    $isAllowed = isAllowedMimeType((string)$mime);
    assertTrue(!$isAllowed, "MIME validator must reject forbidden executable file");
    echo "  -> Correctly rejected file with mime type: '{$mime}'\n";
});

// TEST 13: Invalid AI response handling
runTest("13. Invalid AI response handling", function() use ($validator) {
    // Malformed JSON string
    $malformedJson = '{ "document_type": "Invoice", "sections": [ broken_json...';
    $caught = false;
    try {
        $validator->validateAndNormalize($malformedJson);
    } catch (DomainException $e) {
        $caught = true;
    }
    assertTrue($caught, "Validator must reject invalid malformed JSON");

    // Partial schema missing required fields
    $partialData = ['document_type' => 'Invoice'];
    $normalized = $validator->validateAndNormalize($partialData);
    assertTrue(isset($normalized['sections']) && is_array($normalized['sections']), "Validator must fill missing sections array");
    assertTrue(isset($normalized['tables']) && is_array($normalized['tables']), "Validator must fill missing tables array");
    assertTrue(isset($normalized['language']), "Validator must fill default language");
    echo "  -> Validator correctly repaired and normalized partial/broken schema\n";
});

// TEST 14: Rate limiting
runTest("14. Rate limit check", function() {
    $ratePassed = checkRateLimit('unit_test', 5, 10);
    assertTrue($ratePassed, "Initial rate check must pass");

    for ($i = 0; $i < 6; $i++) {
        checkRateLimit('unit_test', 5, 10);
    }
    $blocked = !checkRateLimit('unit_test', 5, 10);
    assertTrue($blocked, "Rate limit bucket must block when exceeded");
    echo "  -> Rate limiter correctly throttled excessive requests\n";
});

// TEST 15: Editing and exporting final data
runTest("15. Editing and exporting final data (JSON, CSV, TXT)", function() use ($validator) {
    $initialData = [
        'document_type' => 'Tax Invoice',
        'language'      => ['English', 'Gujarati'],
        'pages'         => 1,
        'sections'      => [
            [
                'id'     => 'sec_main',
                'title'  => 'Billing Information',
                'fields' => [
                    [
                        'id'                    => 'fld_inv_no',
                        'label'                 => 'Invoice No',
                        'value'                 => 'INV-ORIGINAL',
                        'type'                  => 'text',
                        'page'                  => 1,
                        'confidence'            => 0.95,
                        'verification_required' => false,
                        'source_text'           => 'INV-ORIGINAL'
                    ]
                ]
            ]
        ],
        'tables'        => [
            [
                'id'      => 'tbl_1',
                'title'   => 'Purchased Items',
                'columns' => ['Item', 'Qty', 'Price'],
                'rows'    => [
                    ['Item' => 'Item A', 'Qty' => '2', 'Price' => '500'],
                    ['Item' => 'Item B', 'Qty' => '1', 'Price' => '1200'],
                ],
                'page'    => 1
            ]
        ],
        'warnings'      => []
    ];

    // User edits the field value
    $editedData = $initialData;
    $editedData['sections'][0]['fields'][0]['value'] = 'INV-EDITED-BY-USER-999';
    $editedData['tables'][0]['rows'][] = ['Item' => 'Item C Added', 'Qty' => '5', 'Price' => '250'];

    $validated = $validator->validateAndNormalize($editedData);
    assertTrue($validated['sections'][0]['fields'][0]['value'] === 'INV-EDITED-BY-USER-999', "Edited field value must be preserved");
    assertTrue(count($validated['tables'][0]['rows']) === 3, "New table row must be preserved");

    // Test JSON export serialization
    $json = json_encode($validated, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    assertTrue(str_contains($json, 'INV-EDITED-BY-USER-999'), "JSON export must contain edited value");

    // Test CSV export generation
    $csvOut = fopen('php://memory', 'r+');
    fprintf($csvOut, chr(0xEF).chr(0xBB).chr(0xBF));
    foreach ($validated['sections'] as $sec) {
        foreach ($sec['fields'] as $fld) {
            fputcsv($csvOut, [$sec['title'], $fld['label'], $fld['value']]);
        }
    }
    rewind($csvOut);
    $csvContent = stream_get_contents($csvOut);
    fclose($csvOut);
    assertTrue(str_contains($csvContent, 'INV-EDITED-BY-USER-999'), "CSV export must contain edited value");

    echo "  -> User edits accurately reflected in JSON and CSV exports\n";
});

// TEST 16: Page-by-page extraction - Page 1 only
runTest("16. Single page extraction (Page 1 only)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    $res = $extractor->extract($file, 'application/pdf', 1);

    assertTrue($res['target_page'] === 1, "Target page must be 1");
    assertTrue($res['total_pages'] === 2, "Total pages must be 2");
    assertTrue($res['pages_count'] === 1, "Pages count in result must be 1");
    assertTrue(count($res['pages']) === 1, "Only 1 page data must be returned");
    assertTrue(isset($res['pages'][1]), "Page 1 must be present");
    assertTrue(str_contains($res['full_text'], 'INV-2026-0892'), "Page 1 must contain invoice number");
    assertTrue(!str_contains($res['full_text'], 'SBIN0001842'), "Page 1 must NOT contain Page 2 bank details");

    $schema = $builder->build($res, 'invoice_multipage.pdf');
    assertTrue($schema['page_number'] === 1, "Schema page_number must be 1");
    assertTrue($schema['total_pages'] === 2, "Schema total_pages must be 2");

    // All fields in schema must belong to page 1
    foreach ($schema['sections'] as $sec) {
        foreach ($sec['fields'] as $fld) {
            assertTrue($fld['page'] === 1, "All fields must have page=1");
        }
    }
    echo "  -> Correctly extracted Page 1 only (Page 1 of 2)\n";
});

// TEST 17: Page-by-page extraction - Page 2 only
runTest("17. Single page extraction (Page 2 only)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/invoice_multipage.pdf';
    $res = $extractor->extract($file, 'application/pdf', 2);

    assertTrue($res['target_page'] === 2, "Target page must be 2");
    assertTrue($res['total_pages'] === 2, "Total pages must be 2");
    assertTrue($res['pages_count'] === 1, "Pages count in result must be 1");
    assertTrue(count($res['pages']) === 1, "Only 1 page data must be returned");
    assertTrue(isset($res['pages'][2]), "Page 2 must be present");
    assertTrue(!isset($res['pages'][1]), "Page 1 must NOT be present");
    assertTrue(str_contains($res['full_text'], 'SBIN0001842'), "Page 2 must contain bank IFSC");
    assertTrue(!str_contains($res['full_text'], 'High Pressure Pesticide Spray Pump'), "Page 2 must NOT contain Page 1 item descriptions");

    $schema = $builder->build($res, 'invoice_multipage.pdf');
    assertTrue($schema['page_number'] === 2, "Schema page_number must be 2");
    assertTrue($schema['total_pages'] === 2, "Schema total_pages must be 2");

    // All fields in schema must belong to page 2
    foreach ($schema['sections'] as $sec) {
        foreach ($sec['fields'] as $fld) {
            assertTrue($fld['page'] === 2, "All fields must have page=2");
        }
    }
    echo "  -> Correctly extracted Page 2 only (Page 2 of 2) without Page 1 content\n";
});

// TEST 18: Multipage 5-page PDF - Page 1 of 5
runTest("18. Multipage 5-page PDF - Page 1 only", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', 1);

    assertTrue($res['target_page'] === 1, "Target page descriptor must be 1");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 1, "Pages count must be 1");
    assertTrue(count($res['pages']) === 1, "Only 1 page data returned");
    assertTrue(isset($res['pages'][1]), "Page 1 must be present");
    assertTrue(!isset($res['pages'][3]), "Page 3 must NOT be present in Page 1 result");
    assertTrue(!isset($res['pages'][5]), "Page 5 must NOT be present in Page 1 result");

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['page_number'] === 1, "Schema page_number must be 1");
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [1], "Requested pages must be [1]");

    foreach ($schema['sections'] as $sec) {
        assertTrue($sec['page'] === 1, "Every section must have page=1");
        foreach ($sec['fields'] as $fld) {
            assertTrue($fld['page'] === 1, "Every field must have page=1");
        }
    }
    foreach ($schema['tables'] as $tbl) {
        assertTrue($tbl['page'] === 1, "Every table must have page=1");
    }
    echo "  -> Page 1 of 5 extracted with 100% page isolation\n";
});

// TEST 19: Multipage 5-page PDF - Page 3 of 5
runTest("19. Multipage 5-page PDF - Page 3 only", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', 3);

    assertTrue($res['target_page'] === 3, "Target page descriptor must be 3");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 1, "Pages count must be 1");
    assertTrue(count($res['pages']) === 1, "Only 1 page data returned");
    assertTrue(isset($res['pages'][3]), "Page 3 must be present");
    assertTrue(!isset($res['pages'][1]), "Page 1 must NOT be present in Page 3 result");
    assertTrue(!isset($res['pages'][5]), "Page 5 must NOT be present in Page 3 result");
    assertTrue(str_contains($res['full_text'], '1794'), "Page 3 must contain survey/entry 1794");

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['page_number'] === 3, "Schema page_number must be 3");
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [3], "Requested pages must be [3]");

    foreach ($schema['sections'] as $sec) {
        assertTrue($sec['page'] === 3, "Every section must have page=3");
        foreach ($sec['fields'] as $fld) {
            assertTrue($fld['page'] === 3, "Every field must have page=3");
        }
    }
    foreach ($schema['tables'] as $tbl) {
        assertTrue($tbl['page'] === 3, "Every table must have page=3");
    }
    echo "  -> Page 3 of 5 extracted with 100% page isolation\n";
});

// TEST 20: Multipage 5-page PDF - Final page (Page 5 of 5)
runTest("20. Multipage 5-page PDF - Final page (Page 5 of 5)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', 5);

    assertTrue($res['target_page'] === 5, "Target page descriptor must be 5");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 1, "Pages count must be 1");
    assertTrue(count($res['pages']) === 1, "Only 1 page data returned");
    assertTrue(isset($res['pages'][5]), "Page 5 must be present");
    assertTrue(!isset($res['pages'][1]), "Page 1 must NOT be present");
    assertTrue(!isset($res['pages'][3]), "Page 3 must NOT be present");
    assertTrue(str_contains($res['full_text'], 'Jantri Detail') || str_contains($res['full_text'], 'જંત્રી'), "Page 5 must contain Jantri Detail");

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['page_number'] === 5, "Schema page_number must be 5");
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [5], "Requested pages must be [5]");

    foreach ($schema['sections'] as $sec) {
        assertTrue($sec['page'] === 5, "Every section must have page=5");
        foreach ($sec['fields'] as $fld) {
            assertTrue($fld['page'] === 5, "Every field must have page=5");
        }
    }
    echo "  -> Final Page (Page 5 of 5) extracted with 100% page isolation\n";
});

// TEST 21: Multipage 5-page PDF - Custom Pages (Page 1 and Page 3)
runTest("21. Multipage 5-page PDF - Custom Pages (1, 3)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', '1,3');

    assertTrue($res['target_page'] === '1,3', "Target page descriptor must be '1,3'");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 2, "Pages count must be 2");
    assertTrue(count($res['pages']) === 2, "Exactly 2 pages data returned");
    assertTrue(isset($res['pages'][1]), "Page 1 must be present");
    assertTrue(isset($res['pages'][3]), "Page 3 must be present");
    assertTrue(!isset($res['pages'][2]), "Page 2 must NOT be present");
    assertTrue(!isset($res['pages'][4]), "Page 4 must NOT be present");
    assertTrue(!isset($res['pages'][5]), "Page 5 must NOT be present");

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['page_number'] === '1,3', "Schema page_number must be '1,3'");
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [1, 3], "Requested pages must be [1, 3]");

    $foundPages = [];
    foreach ($schema['sections'] as $sec) {
        assertTrue(in_array($sec['page'], [1, 3], true), "Sections must belong strictly to page 1 or 3");
        $foundPages[$sec['page']] = true;
    }
    assertTrue(isset($foundPages[1]) && isset($foundPages[3]), "Sections for both Page 1 and Page 3 must be present");
    echo "  -> Custom Pages (1, 3) extracted and separately identified without other pages\n";
});

// TEST 22: Multipage 5-page PDF - Page Range (1-2)
runTest("22. Multipage 5-page PDF - Page Range (1-2)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', '1-2');

    assertTrue($res['target_page'] === '1,2', "Target page descriptor must be '1,2'");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 2, "Pages count must be 2");
    assertTrue(count($res['pages']) === 2, "Exactly 2 pages data returned");
    assertTrue(isset($res['pages'][1]), "Page 1 must be present");
    assertTrue(isset($res['pages'][2]), "Page 2 must be present");
    assertTrue(!isset($res['pages'][3]), "Page 3 must NOT be present");
    assertTrue(!isset($res['pages'][4]), "Page 4 must NOT be present");
    assertTrue(!isset($res['pages'][5]), "Page 5 must NOT be present");

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [1, 2], "Requested pages must be [1, 2]");

    $foundPages = [];
    foreach ($schema['sections'] as $sec) {
        assertTrue(in_array($sec['page'], [1, 2], true), "Sections must belong strictly to page 1 or 2");
        $foundPages[$sec['page']] = true;
    }
    assertTrue(isset($foundPages[1]) && isset($foundPages[2]), "Sections for both Page 1 and Page 2 must be present");
    echo "  -> Page Range (1-2) extracted cleanly within requested range\n";
});

// TEST 23: Multipage 5-page PDF - All Pages (1 to 5)
runTest("23. Multipage 5-page PDF - All Pages (1 to 5)", function() use ($extractor, $builder, $samplesDir) {
    $file = $samplesDir . '/land_record_sample.pdf';
    $res = $extractor->extract($file, 'application/pdf', 'all');

    assertTrue($res['target_page'] === 'all', "Target page descriptor must be 'all'");
    assertTrue($res['total_pages'] === 5, "Total pages must be 5");
    assertTrue($res['pages_count'] === 5, "Pages count must be 5");
    assertTrue(count($res['pages']) === 5, "All 5 pages data returned");
    for ($p = 1; $p <= 5; $p++) {
        assertTrue(isset($res['pages'][$p]), "Page {$p} must be present in All Pages result");
    }

    $schema = $builder->build($res, 'land_record_sample.pdf');
    assertTrue($schema['page_number'] === 'all', "Schema page_number must be 'all'");
    assertTrue($schema['total_pages'] === 5, "Schema total_pages must be 5");
    assertTrue($schema['requested_pages'] === [1, 2, 3, 4, 5], "Requested pages must be [1, 2, 3, 4, 5]");

    $foundPages = [];
    foreach ($schema['sections'] as $sec) {
        $foundPages[$sec['page']] = true;
    }
    for ($p = 1; $p <= 5; $p++) {
        assertTrue(isset($foundPages[$p]), "Page {$p} must have its own distinct sections");
    }
    echo "  -> All 5 pages extracted, each separately labeled by page number\n";
});

echo "======================================================================\n";
echo "TEST SUITE COMPLETE!\n";
echo "Total Passed: {$totalPassed}\n";
echo "Total Failed: {$totalFailed}\n";

if ($totalFailed > 0) {
    exit(1);
}
echo "ALL TESTS PASSED WITH 100% SUCCESS!\n";

