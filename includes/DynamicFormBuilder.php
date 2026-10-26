<?php
/**
 * Dynamic Form Schema Builder & AI Document Intelligence
 * Analyzes unstructured document text and generates dynamic form schemas with sections,
 * fields, and tables matching the document content and layout.
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Validator.php';
require_once dirname(__DIR__) . '/config/database.php';

class DynamicFormBuilder {
    private ?string $openaiApiKey;
    private string $openaiModel;
    private string $openaiBaseUrl;
    private Validator $validator;

    public function __construct(?Validator $validator = null) {
        $this->openaiApiKey = getAppConfig('OPENAI_API_KEY') ?: null;
        $this->openaiModel = (string)getAppConfig('OPENAI_MODEL', 'gpt-4o-mini');
        $this->openaiBaseUrl = rtrim((string)getAppConfig('OPENAI_API_BASE', 'https://api.openai.com/v1'), '/');
        $this->validator = $validator ?? new Validator();
    }

    /**
     * Build dynamic form schema from extraction result
     *
     * @param array $extractionResult Output from DocumentExtractor
     * @param string $originalFilename Original uploaded filename
     * @return array Validated schema conforming to Section 7 contract
     */
    public function build(array $extractionResult, string $originalFilename): array {
        $fullText = $extractionResult['full_text'] ?? '';
        $pagesData = $extractionResult['pages'] ?? [];
        $languages = $extractionResult['languages_detected'] ?? ['English'];
        $pagesCount = (int)($extractionResult['pages_count'] ?? count($pagesData));
        $targetPage = $extractionResult['target_page'] ?? null;
        $requestedPages = $extractionResult['requested_pages'] ?? (is_numeric($targetPage) ? [(int)$targetPage] : array_keys($pagesData));
        $totalPages = (int)($extractionResult['total_pages'] ?? $pagesCount);

        // If an OpenAI API key is configured, attempt AI structured extraction
        if (!empty($this->openaiApiKey)) {
            try {
                $aiSchema = $this->extractWithOpenAi($fullText, $pagesData, $languages, $pagesCount, $originalFilename);
                if (is_array($aiSchema)) {
                    $aiSchema['page_number'] = is_numeric($targetPage) ? (int)$targetPage : ($targetPage ?: 'all');
                    $aiSchema['requested_pages'] = $requestedPages;
                    $aiSchema['total_pages'] = $totalPages;
                    return $this->validator->validateAndNormalize($aiSchema);
                }
            } catch (Throwable $e) {
                error_log("OpenAI extraction fallback triggered: " . $e->getMessage());
            }
        }

        // Local semantic document parsing engine (Fast, zero-latency, offline-capable)
        $localSchema = $this->parseLocally($fullText, $pagesData, $languages, $pagesCount, $originalFilename, $targetPage, $totalPages, $requestedPages);
        return $this->validator->validateAndNormalize($localSchema);
    }

    /**
     * Call OpenAI API for structured extraction
     */
    private function extractWithOpenAi(string $fullText, array $pagesData, array $languages, int $pagesCount, string $originalFilename): ?array {
        $url = $this->openaiBaseUrl . '/chat/completions';

        $systemPrompt = <<<PROMPT
You are an expert document-processing architect and OCR data extractor.
Analyze the provided document text and reconstruct its complete, dynamic structure as JSON.

CRITICAL RULES:
1. NEVER use a hardcoded or fixed form schema. Every document must generate its own fields, sections, and tables dynamically based solely on its actual content and layout.
2. Group related information into meaningful sections with descriptive titles.
3. If the document contains tabular data (items, fees, entries, lists with columns), extract them into the "tables" array with exact columns and rows.
4. For each field, determine its appropriate type: "text", "number", "date", "currency", "checkbox", or "textarea".
5. Preserve original text, punctuation, and Gujarati Unicode characters exactly. Do NOT translate Gujarati to English or invent missing values.
6. Calculate confidence (0.0 to 1.0) and set verification_required to true if text is ambiguous, degraded, or uncertain.
7. Return strictly valid JSON adhering to the specified contract.

JSON CONTRACT:
{
  "document_type": "detected document type or unknown",
  "language": ["Gujarati", "English"],
  "pages": 1,
  "sections": [
    {
      "id": "sec_1",
      "title": "Detected Section Title",
      "fields": [
        {
          "id": "fld_1",
          "label": "Detected Label",
          "value": "Recognized Original Value",
          "type": "text",
          "page": 1,
          "confidence": 0.95,
          "verification_required": false,
          "source_text": "Original recognized text"
        }
      ]
    }
  ],
  "tables": [
    {
      "id": "tbl_1",
      "title": "Detected Table Title",
      "columns": ["Col 1", "Col 2"],
      "rows": [
        {"Col 1": "Val 1", "Col 2": "Val 2"}
      ],
      "page": 1
    }
  ],
  "warnings": []
}
PROMPT;

        $userMessage = "Original Filename: {$originalFilename}\n";
        $userMessage .= "Detected Languages: " . implode(', ', $languages) . "\n";
        $userMessage .= "Total Pages: {$pagesCount}\n\n";
        $userMessage .= "DOCUMENT OCR CONTENT:\n" . mb_substr($fullText, 0, 15000);

        $payload = [
            'model' => $this->openaiModel,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.1,
            'max_tokens' => 4000,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openaiApiKey,
            ],
            CURLOPT_TIMEOUT => 40,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $errNo = curl_errno($ch);
        $errMsg = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errNo !== 0) {
            throw new RuntimeException("cURL error communicating with OpenAI: {$errMsg}");
        }

        if ($httpCode !== 200) {
            throw new RuntimeException("OpenAI API returned HTTP {$httpCode}: {$response}");
        }

        $decodedResponse = json_decode((string)$response, true);
        $content = $decodedResponse['choices'][0]['message']['content'] ?? null;

        if (!$content) {
            throw new RuntimeException("Empty response content from OpenAI API");
        }

        $parsed = json_decode($content, true);
        if (!is_array($parsed)) {
            throw new RuntimeException("OpenAI returned non-JSON response");
        }

        return $parsed;
    }

    /**
     * Local Semantic Document Parser
     * Extracts dynamic sections, key-value pairs, multiline blocks, and tables
     * strictly grouped by each original page without any fixed schema assumptions.
     */
    public function parseLocally(
        string $fullText,
        array $pagesData,
        array $languages,
        int $pagesCount,
        string $originalFilename,
        int|string|null $targetPage = null,
        ?int $totalPages = null,
        array $requestedPages = []
    ): array {
        // 1. Detect Document Type
        $docType = $this->detectDocumentType($fullText, $originalFilename);

        $sections = [];
        $tables = [];
        $warnings = [];

        $secIndex = 1;
        $fldIndex = 1;
        $tblIndex = 1;

        if (empty($pagesData)) {
            $pagesData = [1 => ['page' => 1, 'text' => $fullText]];
        }

        // Parse each page independently so content is strictly grouped by original page
        foreach ($pagesData as $pageNum => $pData) {
            $pageNum = (int)$pageNum;
            $pageText = $pData['text'] ?? '';
            $trimmedPageText = trim($pageText);

            if ($trimmedPageText === '') {
                $warnings[] = "Page {$pageNum}: No readable text detected on this page.";
                $sections[] = [
                    'id'     => "sec_{$secIndex}",
                    'title'  => "Page {$pageNum} Information",
                    'page'   => $pageNum,
                    'fields' => [
                        [
                            'id'                    => "fld_{$fldIndex}",
                            'label'                 => 'Status',
                            'value'                 => 'No extractable text found on this page.',
                            'type'                  => 'text',
                            'page'                  => $pageNum,
                            'confidence'            => 0.0,
                            'verification_required' => true,
                            'source_text'           => '',
                        ]
                    ]
                ];
                $secIndex++;
                $fldIndex++;
                continue;
            }

            $lines = preg_split('/\r\n|\r|\n/', $pageText);

            $currentSecTitle = "General Information";
            $currentSecFields = [];
            $hasExplicitHeading = false;

            $inTable = false;
            $tableTitle = "Detected Table";
            $tableColumns = [];
            $tableRows = [];

            foreach ($lines as $line) {
                $trimmed = trim($line);

                // Skip page delimiter lines if present in text
                if (preg_match('/^---\s*Page\s*\d+\s*---$/i', $trimmed)) {
                    continue;
                }

                if ($trimmed === '') {
                    if ($inTable && count($tableRows) >= 1) {
                        $tables[] = [
                            'id'      => "tbl_{$tblIndex}",
                            'title'   => $tableTitle,
                            'columns' => $tableColumns,
                            'rows'    => $tableRows,
                            'page'    => $pageNum,
                        ];
                        $tblIndex++;
                        $inTable = false;
                        $tableColumns = [];
                        $tableRows = [];
                    }
                    continue;
                }

                // Check section heading
                if ($this->isSectionHeading($trimmed)) {
                    if (!empty($currentSecFields)) {
                        $sections[] = [
                            'id'     => "sec_{$secIndex}",
                            'title'  => $currentSecTitle,
                            'page'   => $pageNum,
                            'fields' => $currentSecFields,
                        ];
                        $secIndex++;
                        $currentSecFields = [];
                    }
                    $currentSecTitle = rtrim($trimmed, ': ');
                    $hasExplicitHeading = true;
                    continue;
                }

                // Check table row
                if ($this->isTableRow($trimmed, $tableColumns)) {
                    if (!$inTable) {
                        $columns = $this->extractColumnsFromLine($trimmed);
                        if (count($columns) >= 2) {
                            $inTable = true;
                            $tableTitle = ($hasExplicitHeading ? $currentSecTitle : "Page {$pageNum}") . " Items";
                            $tableColumns = $columns;
                            $tableRows = [];
                            continue;
                        }
                    } else {
                        $rowCells = $this->splitRowCells($trimmed, count($tableColumns));
                        if (!empty($rowCells)) {
                            $rowAssoc = [];
                            foreach ($tableColumns as $cIdx => $cName) {
                                $rowAssoc[$cName] = $rowCells[$cIdx] ?? '';
                            }
                            $tableRows[] = $rowAssoc;
                            continue;
                        }
                    }
                } else {
                    if ($inTable && count($tableRows) >= 1) {
                        $tables[] = [
                            'id'      => "tbl_{$tblIndex}",
                            'title'   => $tableTitle,
                            'columns' => $tableColumns,
                            'rows'    => $tableRows,
                            'page'    => $pageNum,
                        ];
                        $tblIndex++;
                        $inTable = false;
                        $tableColumns = [];
                        $tableRows = [];
                    }
                }

                // Detect key-value pairs
                $kvPairs = $this->extractKeyValuePairs($trimmed);
                if (!empty($kvPairs)) {
                    foreach ($kvPairs as $pair) {
                        $fieldId = "fld_{$fldIndex}";
                        $fldIndex++;

                        $val = $pair['value'];
                        $type = $this->inferFieldType($pair['label'], $val);
                        $conf = $this->estimateConfidence($val, $pair['source_text']);
                        $verifReq = $conf < 0.80 || str_contains($val, '?');

                        $currentSecFields[] = [
                            'id'                    => $fieldId,
                            'label'                 => $pair['label'],
                            'value'                 => $val,
                            'type'                  => $type,
                            'page'                  => $pageNum,
                            'confidence'            => $conf,
                            'verification_required' => $verifReq,
                            'source_text'           => $pair['source_text'],
                        ];
                    }
                } else {
                    // Freeform text line or paragraph
                    if (mb_strlen($trimmed) > 5) {
                        $fieldId = "fld_{$fldIndex}";
                        $fldIndex++;

                        $label = mb_substr($trimmed, 0, 30) . (mb_strlen($trimmed) > 30 ? '...' : '');
                        $currentSecFields[] = [
                            'id'                    => $fieldId,
                            'label'                 => $label,
                            'value'                 => $trimmed,
                            'type'                  => mb_strlen($trimmed) > 80 ? 'textarea' : 'text',
                            'page'                  => $pageNum,
                            'confidence'            => 0.90,
                            'verification_required' => false,
                            'source_text'           => $trimmed,
                        ];
                    }
                }
            }

            // Save pending table for this page
            if ($inTable && count($tableRows) >= 1) {
                $tables[] = [
                    'id'      => "tbl_{$tblIndex}",
                    'title'   => $tableTitle,
                    'columns' => $tableColumns,
                    'rows'    => $tableRows,
                    'page'    => $pageNum,
                ];
                $tblIndex++;
            }

            // Save pending section for this page
            if (!empty($currentSecFields)) {
                $sections[] = [
                    'id'     => "sec_{$secIndex}",
                    'title'  => $currentSecTitle,
                    'page'   => $pageNum,
                    'fields' => $currentSecFields,
                ];
                $secIndex++;
            } elseif (!$hasExplicitHeading && empty($tables)) {
                // If page had text but neither fields nor tables were built, provide a single container
                $sections[] = [
                    'id'     => "sec_{$secIndex}",
                    'title'  => "Page {$pageNum} Information",
                    'page'   => $pageNum,
                    'fields' => [
                        [
                            'id'                    => "fld_{$fldIndex}",
                            'label'                 => 'Content',
                            'value'                 => $trimmedPageText,
                            'type'                  => 'textarea',
                            'page'                  => $pageNum,
                            'confidence'            => 0.85,
                            'verification_required' => false,
                            'source_text'           => $trimmedPageText,
                        ]
                    ]
                ];
                $secIndex++;
                $fldIndex++;
            }
        }

        if (empty($requestedPages)) {
            $requestedPages = array_keys($pagesData);
        }

        $pageNumberDescriptor = (count($requestedPages) === 1)
            ? $requestedPages[0]
            : ((count($requestedPages) === $totalPages && $totalPages > 1) ? 'all' : implode(',', $requestedPages));

        return [
            'document_type'   => $docType,
            'language'        => $languages,
            'pages'           => $totalPages ?? max(1, $pagesCount),
            'page_number'     => $pageNumberDescriptor,
            'requested_pages' => $requestedPages,
            'total_pages'     => $totalPages ?? max(1, $pagesCount),
            'sections'        => $sections,
            'tables'          => $tables,
            'warnings'        => $warnings,
        ];
    }

    /**
     * Determine document type based on vocabulary
     */
    private function detectDocumentType(string $text, string $filename): string {
        $lower = mb_strtolower($text . ' ' . $filename);

        if (str_contains($lower, 'tax invoice') || str_contains($lower, 'retail invoice') || str_contains($lower, 'invoice')) {
            return 'Tax Invoice';
        }
        if (str_contains($lower, 'ગામ નમૂનો') || str_contains($lower, '૭/૧૨') || str_contains($lower, '૮-અ') || str_contains($lower, 'હક્ક પત્રક') || str_contains($lower, 'જમીન મહેસૂલ') || str_contains($lower, 'land record')) {
            return 'Gujarat Land Record (૭/૧૨ - ૮-અ)';
        }
        if (str_contains($lower, 'receipt') || str_contains($lower, 'પાકી પહોંચ') || str_contains($lower, 'voucher') || str_contains($lower, 'ચુકવણી રસીદ')) {
            return 'Receipt / Voucher';
        }
        if (str_contains($lower, 'certificate') || str_contains($lower, 'પ્રમાણપત્ર') || str_contains($lower, 'degree')) {
            return 'Certificate';
        }
        if (str_contains($lower, 'agreement') || str_contains($lower, 'contract') || str_contains($lower, 'કરાર')) {
            return 'Agreement / Contract';
        }

        return 'General Document';
    }

    /**
     * Check if a line is a section heading
     */
    private function isSectionHeading(string $line): bool {
        // Skip lines that have a colon followed by a value (key-value line)
        if (preg_match('/^[^:]{3,40}:\s+\S+/', $line)) {
            return false;
        }

        // Section keywords in English or Gujarati
        $headingKeywords = [
            'itemized purchases', 'bank details', 'terms and conditions', 'bill to', 'ship to',
            'summary & terms', 'ખાતેદારની વિગતો', 'જમીનની વિગતો', 'બીજી વિગતો', 'અન્ય વિગતો',
            'નોંધણી વિગત', 'ચુકવણી વિગત', 'સામાન્ય શરતો', 'particulars', 'specifications'
        ];

        $lower = mb_strtolower($line);
        foreach ($headingKeywords as $kw) {
            if (str_starts_with($lower, $kw)) {
                return true;
            }
        }

        // ALL-CAPS short line without numbers or colons
        if (mb_strlen($line) <= 45 && preg_match('/^[A-Z\s\-_&]{4,}$/', $line) && !preg_match('/\d/', $line)) {
            return true;
        }

        return false;
    }

    /**
     * Check if a line looks like a table row
     */
    private function isTableRow(string $line, array $currentColumns): bool {
        // If columns exist, line must have matching segment structure or multiple numbers/spaces
        if (!empty($currentColumns)) {
            $parts = preg_split('/\s{2,}|\t|\|/', trim($line));
            return count($parts) >= 2;
        }

        // Detect potential table headers
        if (preg_match('/(item\s+description|description|hsn\s+code|qty|quantity|rate|unit\s+price|amount|વિગત|જથ્થો|ભાવ|રકમ)/i', $line)) {
            $parts = preg_split('/\s{2,}|\t|\|/', trim($line));
            return count($parts) >= 2;
        }

        return false;
    }

    /**
     * Extract table columns from header line
     */
    private function extractColumnsFromLine(string $line): array {
        $parts = preg_split('/\s{2,}|\t|\|/', trim($line));
        $columns = [];
        foreach ($parts as $p) {
            $colName = trim($p);
            if ($colName !== '') {
                $columns[] = $colName;
            }
        }
        return $columns;
    }

    /**
     * Split a data row into cells matching columns
     */
    private function splitRowCells(string $line, int $expectedColCount): array {
        $parts = preg_split('/\s{2,}|\t|\|/', trim($line));
        $cells = [];
        foreach ($parts as $p) {
            $cells[] = trim($p);
        }
        return $cells;
    }

    /**
     * Extract one or more Key-Value pairs from a single line
     */
    private function extractKeyValuePairs(string $line): array {
        $pairs = [];

        // Check for multiple pairs separated by 3 or more spaces
        // e.g. "Invoice No: INV-0892    Invoice Date: 14/10/2026"
        $segments = preg_split('/\s{3,}/', $line);
        foreach ($segments as $seg) {
            $seg = trim($seg);
            if (str_contains($seg, ':')) {
                [$label, $val] = explode(':', $seg, 2);
                $label = trim($label);
                $val = trim($val);
                if ($label !== '' && mb_strlen($label) <= 50) {
                    $pairs[] = [
                        'label'       => $label,
                        'value'       => $val,
                        'source_text' => $seg,
                    ];
                }
            } elseif (preg_match('/^([\p{L}\s]{2,25})\s*[-–]\s*(.+)$/u', $seg, $m)) {
                $pairs[] = [
                    'label'       => trim($m[1]),
                    'value'       => trim($m[2]),
                    'source_text' => $seg,
                ];
            }
        }

        return $pairs;
    }

    /**
     * Infer the appropriate HTML input type
     */
    private function inferFieldType(string $label, string $value): string {
        $lblLower = mb_strtolower($label);
        $valTrim = trim($value);

        // Date detection
        if (str_contains($lblLower, 'date') || str_contains($lblLower, 'તારીખ') ||
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $valTrim) ||
            preg_match('/^\d{1,2}[\/\.-]\d{1,2}[\/\.-]\d{2,4}$/', $valTrim)) {
            return 'date';
        }

        // Currency detection
        if (str_contains($lblLower, 'amount') || str_contains($lblLower, 'total') ||
            str_contains($lblLower, 'rate') || str_contains($lblLower, 'price') ||
            str_contains($lblLower, 'tax') || str_contains($lblLower, 'રકમ') ||
            str_contains($lblLower, 'આકાર') || preg_match('/^(?:Rs\.?|₹|\$|€)\s*[\d,]+(?:\.\d+)?$/i', $valTrim)) {
            return 'currency';
        }

        // Number detection
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $valTrim) && !preg_match('/[a-zA-Z]/', $valTrim)) {
            return 'number';
        }

        // Checkbox detection
        if (in_array(strtolower($valTrim), ['true', 'false', 'yes', 'no', 'હા', 'ના', '[x]', '[ ]', 'checked'], true)) {
            return 'checkbox';
        }

        // Multiline / Textarea
        if (mb_strlen($valTrim) > 80 || str_contains($valTrim, "\n") || str_contains($lblLower, 'details') || str_contains($lblLower, 'terms') || str_contains($lblLower, 'વિગત')) {
            return 'textarea';
        }

        return 'text';
    }

    /**
     * Estimate extraction confidence based on character cleanliness
     */
    private function estimateConfidence(string $value, string $sourceText): float {
        if ($value === '') {
            return 0.70;
        }

        $conf = 0.95;

        // OCR noise indicators
        if (str_contains($value, '?') || str_contains($value, '~') || str_contains($value, '')) {
            $conf -= 0.25;
        }

        // Mixed unexpected symbols
        if (preg_match('/[|\^\$@#]{2,}/', $value)) {
            $conf -= 0.15;
        }

        return round(max(0.50, min(0.99, $conf)), 2);
    }
}
