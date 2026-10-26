<?php
/**
 * Dynamic Form Schema Validator & Data Integrity Guard
 * Validates JSON schema contract, normalizes field types, ensures unique IDs,
 * handles confidence thresholds and verification flags.
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

class Validator {
    private const ALLOWED_TYPES = [
        'text',
        'number',
        'date',
        'currency',
        'checkbox',
        'textarea',
    ];

    /**
     * Validate and normalize a document extraction JSON structure against the mandatory contract
     * 
     * @param mixed $data Raw data from OpenAI or fallback extractor
     * @return array Normalized, strictly validated structure
     * @throws DomainException If structure violates mandatory rules
     */
    public function validateAndNormalize(mixed $data): array {
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (!is_array($decoded)) {
                throw new DomainException("Invalid JSON provided to validator: " . json_last_error_msg());
            }
            $data = $decoded;
        }

        if (!is_array($data)) {
            throw new DomainException("Extraction data must be an object/array");
        }

        $normalized = [
            'document_type' => !empty($data['document_type']) ? trim((string)$data['document_type']) : 'unknown',
            'language'      => $this->normalizeLanguages($data['language'] ?? null),
            'pages'         => max(1, (int)($data['pages'] ?? 1)),
            'sections'      => [],
            'tables'        => [],
            'warnings'      => is_array($data['warnings'] ?? null) ? array_values(array_map('strval', $data['warnings'])) : [],
        ];

        if (isset($data['page_number'])) {
            $normalized['page_number'] = is_numeric($data['page_number']) ? (int)$data['page_number'] : (string)$data['page_number'];
        }
        if (isset($data['total_pages'])) {
            $normalized['total_pages'] = max(1, (int)$data['total_pages']);
        }
        if (isset($data['requested_pages']) && is_array($data['requested_pages'])) {
            $normalized['requested_pages'] = array_values(array_map('intval', $data['requested_pages']));
        }

        // Validate & normalize sections
        $rawSections = $data['sections'] ?? [];
        if (!is_array($rawSections)) {
            $rawSections = [];
        }

        $usedFieldIds = [];
        $usedSectionIds = [];
        $secIndex = 1;

        foreach ($rawSections as $sec) {
            if (!is_array($sec)) {
                continue;
            }

            $secTitle = trim((string)($sec['title'] ?? "Section {$secIndex}"));
            if ($secTitle === '') {
                $secTitle = "Section {$secIndex}";
            }

            $secId = !empty($sec['id']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$sec['id']) : "sec_{$secIndex}";
            while (isset($usedSectionIds[$secId])) {
                $secId .= '_' . bin2hex(random_bytes(2));
            }
            $usedSectionIds[$secId] = true;

            $normalizedFields = [];
            $rawFields = $sec['fields'] ?? [];
            if (is_array($rawFields)) {
                $fldIndex = 1;
                foreach ($rawFields as $fld) {
                    if (!is_array($fld)) {
                        continue;
                    }

                    $fieldLabel = trim((string)($fld['label'] ?? "Field {$fldIndex}"));
                    if ($fieldLabel === '') {
                        $fieldLabel = "Field {$fldIndex}";
                    }

                    $fieldId = !empty($fld['id']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$fld['id']) : "{$secId}_fld_{$fldIndex}";
                    while (isset($usedFieldIds[$fieldId])) {
                        $fieldId .= '_' . bin2hex(random_bytes(2));
                    }
                    $usedFieldIds[$fieldId] = true;

                    // Type normalization
                    $rawType = strtolower(trim((string)($fld['type'] ?? 'text')));
                    $fieldType = in_array($rawType, self::ALLOWED_TYPES, true) ? $rawType : 'text';

                    // Confidence calculation & verification flag
                    $conf = isset($fld['confidence']) ? (float)$fld['confidence'] : 0.90;
                    $conf = max(0.0, min(1.0, round($conf, 2)));

                    $rawVal = $fld['value'] ?? null;
                    $fieldVal = $rawVal !== null ? (string)$rawVal : '';

                    $rawSource = $fld['source_text'] ?? null;
                    $sourceText = $rawSource !== null ? (string)$rawSource : $fieldVal;

                    $verificationRequired = !empty($fld['verification_required']) || $conf < 0.78;

                    // If source text contains OCR noise or question marks, trigger verification
                    if (str_contains($sourceText, '???') || str_contains($sourceText, "\u{FFFD}")) {
                        $verificationRequired = true;
                        $conf = min($conf, 0.65);
                    }

                    $normalizedFields[] = [
                        'id'                    => $fieldId,
                        'label'                 => $fieldLabel,
                        'value'                 => $fieldVal,
                        'type'                  => $fieldType,
                        'page'                  => max(1, (int)($fld['page'] ?? 1)),
                        'confidence'            => $conf,
                        'verification_required' => $verificationRequired,
                        'source_text'           => $sourceText,
                    ];

                    $fldIndex++;
                }
            }

            $normalized['sections'][] = [
                'id'     => $secId,
                'title'  => $secTitle,
                'page'   => max(1, (int)($sec['page'] ?? ($normalizedFields[0]['page'] ?? 1))),
                'fields' => $normalizedFields,
            ];

            $secIndex++;
        }

        // Validate & normalize tables
        $rawTables = $data['tables'] ?? [];
        if (is_array($rawTables)) {
            $tblIndex = 1;
            foreach ($rawTables as $tbl) {
                if (!is_array($tbl)) {
                    continue;
                }

                $tblId = !empty($tbl['id']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$tbl['id']) : "tbl_{$tblIndex}";
                $tblTitle = trim((string)($tbl['title'] ?? "Table {$tblIndex}"));
                $page = max(1, (int)($tbl['page'] ?? 1));

                $columns = [];
                if (!empty($tbl['columns']) && is_array($tbl['columns'])) {
                    foreach ($tbl['columns'] as $col) {
                        $colName = trim((string)$col);
                        if ($colName !== '') {
                            $columns[] = $colName;
                        }
                    }
                }

                $rows = [];
                if (!empty($tbl['rows']) && is_array($tbl['rows'])) {
                    foreach ($tbl['rows'] as $row) {
                        if (is_array($row)) {
                            // Can be associative (col => val) or indexed array
                            $cleanRow = [];
                            foreach ($row as $k => $v) {
                                $cleanRow[$k] = $v !== null ? (string)$v : '';
                            }
                            $rows[] = $cleanRow;
                        }
                    }
                }

                $normalized['tables'][] = [
                    'id'      => $tblId,
                    'title'   => $tblTitle,
                    'columns' => array_values($columns),
                    'rows'    => array_values($rows),
                    'page'    => $page,
                ];

                $tblIndex++;
            }
        }

        return $normalized;
    }

    /**
     * Normalize detected languages list
     */
    private function normalizeLanguages(mixed $lang): array {
        if (is_string($lang)) {
            $lang = explode(',', $lang);
        }

        if (!is_array($lang) || empty($lang)) {
            return ['English'];
        }

        $result = [];
        foreach ($lang as $l) {
            $lClean = trim((string)$l);
            if ($lClean !== '' && !in_array($lClean, $result, true)) {
                $result[] = $lClean;
            }
        }

        return !empty($result) ? $result : ['English'];
    }
}
