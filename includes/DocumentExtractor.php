<?php
/**
 * Document Extractor Engine
 * PDF embedded text extraction, Poppler rendering, and Tesseract OCR with English + Gujarati
 * Universal Dynamic Document Text Extractor
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';

class DocumentExtractor {
    private string $popplerBinDir;
    private string $tesseractBin;
    private string $tessdataPrefix;
    private string $pythonBin;
    private string $tempDir;

    public function __construct() {
        // Resolve executables from config or system paths
        $this->popplerBinDir = $this->resolvePopplerBinDir();
        $this->tesseractBin = $this->resolveTesseractBin();
        $this->tessdataPrefix = (string)getAppConfig('TESSDATA_PREFIX', 'C:\tesseract-ocr\tessdata');
        $this->pythonBin = $this->resolvePythonBin();

        $this->tempDir = dirname(__DIR__) . '/storage/tmp';
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0777, true);
        }
    }

    /**
     * Locate pdftotext executable directory
     */
    private function resolvePopplerBinDir(): string {
        $configDir = (string)getAppConfig('POPPLER_BIN_DIR', '');
        if ($configDir !== '' && is_dir($configDir)) {
            return rtrim($configDir, "\\/");
        }

        $candidates = [
            'C:\Program Files\Git\mingw64\bin',
            'C:\poppler\poppler-25.07.0\Library\bin',
            'C:\poppler\bin',
            'C:\tools\poppler\bin',
            'C:\Program Files\poppler\bin',
        ];

        foreach ($candidates as $dir) {
            if (file_exists($dir . '\pdftotext.exe')) {
                return $dir;
            }
        }

        return 'C:\Program Files\Git\mingw64\bin';
    }

    /**
     * Locate Tesseract executable
     */
    private function resolveTesseractBin(): string {
        $configBin = (string)getAppConfig('TESSERACT_BIN', '');
        if ($configBin !== '' && file_exists($configBin)) {
            return $configBin;
        }

        $candidates = [
            'C:\tesseract-ocr\tesseract.exe',
            'C:\Program Files\Tesseract-OCR\tesseract.exe',
            'C:\Program Files (x86)\Tesseract-OCR\tesseract.exe',
        ];

        foreach ($candidates as $bin) {
            if (file_exists($bin)) {
                return $bin;
            }
        }

        return 'tesseract';
    }

    /**
     * Locate Python executable for rendering support
     */
    private function resolvePythonBin(): string {
        $configBin = (string)getAppConfig('PYTHON_BIN', '');
        if ($configBin !== '' && file_exists($configBin)) {
            return $configBin;
        }

        $candidates = [
            'C:\Users\ADMIN\AppData\Local\Programs\Python\Python314\python.exe',
            'C:\Users\ADMIN\AppData\Local\Programs\Python\Python312\python.exe',
            'C:\Users\ADMIN\AppData\Local\Programs\Python\Python311\python.exe',
            'C:\Python312\python.exe',
            'C:\Python311\python.exe',
        ];

        foreach ($candidates as $bin) {
            if (file_exists($bin)) {
                return $bin;
            }
        }

        return 'python';
    }

    /**
     * Safely execute a system command and return exit code, stdout, and stderr
     */
    private function executeCommand(string $command, ?string $cwd = null, array $extraEnv = []): array {
        $descriptors = [
            0 => ['pipe', 'r'], // stdin
            1 => ['pipe', 'w'], // stdout
            2 => ['pipe', 'w'], // stderr
        ];

        $env = array_merge($_ENV, $extraEnv);
        if (!empty($this->tessdataPrefix)) {
            $env['TESSDATA_PREFIX'] = $this->tessdataPrefix;
        }
        if (!empty($this->popplerBinDir)) {
            $env['PATH'] = $this->popplerBinDir . ';' . (getenv('PATH') ?: '');
        }

        $process = proc_open($command, $descriptors, $pipes, $cwd, $env);

        if (!is_resource($process)) {
            return ['code' => -1, 'stdout' => '', 'stderr' => 'Failed to spawn process'];
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return [
            'code'   => $exitCode,
            'stdout' => (string)$stdout,
            'stderr' => (string)$stderr,
        ];
    }

    /**
     * Locate total page count of any PDF document
     */
    public function getPdfTotalPages(string $filePath): int {
        // 1. Try python with pypdfium2 (accurate & fast)
        if (file_exists($this->pythonBin)) {
            $cmd = sprintf(
                '"%s" -c "import pypdfium2 as p; print(len(p.PdfDocument(r\'%s\')))"',
                $this->pythonBin,
                $filePath
            );
            $res = $this->executeCommand($cmd);
            if ($res['code'] === 0 && is_numeric(trim($res['stdout']))) {
                $count = (int)trim($res['stdout']);
                if ($count > 0) return $count;
            }
        }

        // 2. Try pdftotext embedded output to count form-feed characters
        $pdftotextBin = $this->popplerBinDir . '\pdftotext.exe';
        if (file_exists($pdftotextBin)) {
            $tempTxtFile = $this->tempDir . '/txt_cnt_' . bin2hex(random_bytes(8)) . '.txt';
            $cmd = sprintf(
                '"%s" -enc UTF-8 %s %s',
                $pdftotextBin,
                escapeshellarg($filePath),
                escapeshellarg($tempTxtFile)
            );
            $res = $this->executeCommand($cmd, $this->popplerBinDir);
            if ($res['code'] === 0 && file_exists($tempTxtFile)) {
                $content = (string)file_get_contents($tempTxtFile);
                @unlink($tempTxtFile);
                $ffCount = substr_count($content, "\x0c");
                if ($ffCount > 0) return $ffCount;
            }
        }

        // 3. Fast binary inspection fallback: search for /Type /Page
        $content = @file_get_contents($filePath);
        if ($content !== false) {
            $matches = [];
            preg_match_all('/\/Type\s*\/Page\b(?!\s*s)/', $content, $matches);
            if (!empty($matches[0])) {
                return count($matches[0]);
            }
        }

        return 1;
    }

    /**
     * Extract text and layout metadata from any supported document
     */
    public function extract(string $filePath, string $mimeType, int|string|null $targetPage = null): array {
        if (!file_exists($filePath) || filesize($filePath) === 0) {
            throw new InvalidArgumentException("File does not exist or is empty: {$filePath}");
        }

        $mimeType = strtolower($mimeType);

        if ($mimeType === 'application/pdf') {
            return $this->extractFromPdf($filePath, $targetPage);
        } elseif (str_starts_with($mimeType, 'image/')) {
            return $this->extractFromImage($filePath);
        }

        throw new InvalidArgumentException("Unsupported document MIME type: {$mimeType}");
    }

    /**
     * Process PDF document (Text-based with embedded extraction or Scanned with OCR)
     */
    public function extractFromPdf(string $filePath, int|string|null $targetPage = null): array {
        $pdftotextBin = $this->popplerBinDir . '\pdftotext.exe';
        $totalPages = $this->getPdfTotalPages($filePath);

        // Normalize targetPage if specified
        $isSinglePage = false;
        $pageToExtract = null;
        if ($targetPage !== null && $targetPage !== 'all' && $targetPage !== '') {
            $pInt = (int)$targetPage;
            if ($pInt >= 1) {
                $pageToExtract = max(1, min($totalPages, $pInt));
                $isSinglePage = true;
            }
        }

        // ---------------------------------------------------------
        // Single-Page Extraction: Extract ONLY the requested page
        // ---------------------------------------------------------
        if ($isSinglePage && $pageToExtract !== null) {
            $pageText = '';
            $embeddedSuccess = false;

            if (file_exists($pdftotextBin)) {
                $tempTxtFile = $this->tempDir . '/txt_p' . $pageToExtract . '_' . bin2hex(random_bytes(8)) . '.txt';
                $cmd = sprintf(
                    '"%s" -f %d -l %d -layout -enc UTF-8 %s %s',
                    $pdftotextBin,
                    $pageToExtract,
                    $pageToExtract,
                    escapeshellarg($filePath),
                    escapeshellarg($tempTxtFile)
                );

                $res = $this->executeCommand($cmd, $this->popplerBinDir);
                if ($res['code'] === 0 && file_exists($tempTxtFile)) {
                    $pageText = (string)file_get_contents($tempTxtFile);
                    $embeddedSuccess = true;
                    @unlink($tempTxtFile);
                }
            }

            $pageText = trim($pageText, "\x0c\r\n");
            $method = 'embedded';
            $layout = [];
            $confidence = 0.98;

            // If page text is sparse (< 30 chars), run high-res OCR fallback on this page
            if (mb_strlen(trim($pageText)) < 30) {
                $pageImg = $this->renderPdfPageToImage($filePath, $pageToExtract);
                if ($pageImg && file_exists($pageImg)) {
                    $ocrRes = $this->runTesseractOcr($pageImg);
                    @unlink($pageImg);
                    if (mb_strlen(trim($ocrRes['text'])) > mb_strlen(trim($pageText))) {
                        $pageText = $ocrRes['text'];
                        $layout = $ocrRes['layout'] ?? [];
                        $confidence = $ocrRes['avg_confidence'] ?? 0.85;
                        $method = 'ocr';
                    }
                }
            }

            $pagesData = [
                $pageToExtract => [
                    'page'        => $pageToExtract,
                    'text'        => $pageText,
                    'method'      => $method,
                    'char_count'  => mb_strlen($pageText),
                    'words_count' => str_word_count($pageText),
                    'layout'      => $layout,
                    'confidence'  => $confidence,
                ]
            ];

            $fullText = "--- Page {$pageToExtract} ---\n" . trim($pageText);
            $languages = $this->detectLanguages($fullText);

            return [
                'document_type'      => 'pdf',
                'is_scanned'         => ($method === 'ocr'),
                'pages_count'        => 1,
                'total_pages'        => $totalPages,
                'target_page'        => $pageToExtract,
                'pages'              => $pagesData,
                'full_text'          => $fullText,
                'languages_detected' => $languages,
            ];
        }

        // ---------------------------------------------------------
        // All Pages Extraction
        // ---------------------------------------------------------
        $embeddedText = '';
        $embeddedSuccess = false;

        // 1. Try layout-aware embedded text extraction first
        if (file_exists($pdftotextBin)) {
            $tempTxtFile = $this->tempDir . '/txt_' . bin2hex(random_bytes(8)) . '.txt';
            $cmd = sprintf(
                '"%s" -layout -enc UTF-8 %s %s',
                $pdftotextBin,
                escapeshellarg($filePath),
                escapeshellarg($tempTxtFile)
            );

            $res = $this->executeCommand($cmd, $this->popplerBinDir);
            if ($res['code'] === 0 && file_exists($tempTxtFile)) {
                $embeddedText = (string)file_get_contents($tempTxtFile);
                $embeddedSuccess = true;
                @unlink($tempTxtFile);
            }
        }

        // Split embedded text into pages using form feed (\x0c or \f)
        $embeddedPages = [];
        if ($embeddedSuccess && trim($embeddedText) !== '') {
            $rawPages = preg_split('/(?:\f|\x0c)/u', $embeddedText);
            $pNum = 1;
            foreach ($rawPages as $p) {
                $pClean = trim($p);
                if ($pClean !== '' || count($rawPages) === 1) {
                    $embeddedPages[$pNum] = $p;
                    $pNum++;
                }
            }
        }

        // Determine if PDF is scanned or has sparse text
        $totalPages = max($totalPages, max(1, count($embeddedPages)));
        $isScanned = false;
        $totalChars = strlen(trim($embeddedText));

        // If total extracted characters across all pages is tiny (< 50 chars), it is likely a scanned document
        if ($totalChars < 50 || count($embeddedPages) === 0) {
            $isScanned = true;
        }

        $pagesData = [];
        $renderedImages = [];

        // If scanned or need full OCR pass:
        if ($isScanned) {
            $renderedImages = $this->renderPdfToImages($filePath);
            $pageIdx = 1;
            foreach ($renderedImages as $imgFile) {
                $ocrRes = $this->runTesseractOcr($imgFile);
                $pagesData[$pageIdx] = [
                    'page'        => $pageIdx,
                    'text'        => $ocrRes['text'],
                    'method'      => 'ocr',
                    'char_count'  => mb_strlen($ocrRes['text']),
                    'words_count' => str_word_count($ocrRes['text']),
                    'layout'      => $ocrRes['layout'] ?? [],
                    'confidence'  => $ocrRes['avg_confidence'] ?? 0.85,
                ];
                $pageIdx++;
            }
            $totalPages = max($totalPages, count($renderedImages));
        } else {
            // For text-based PDFs: populate pages from embedded layout
            foreach ($embeddedPages as $idx => $pText) {
                // Check if this specific page is blank/scanned image inside a mixed PDF
                if (strlen(trim($pText)) < 30) {
                    // Try page-level OCR
                    $pageImgs = $this->renderPdfPageToImage($filePath, $idx);
                    if ($pageImgs && file_exists($pageImgs)) {
                        $renderedImages[] = $pageImgs;
                        $ocrRes = $this->runTesseractOcr($pageImgs);
                        if (strlen(trim($ocrRes['text'])) > strlen(trim($pText))) {
                            $pagesData[$idx] = [
                                'page'        => $idx,
                                'text'        => $ocrRes['text'],
                                'method'      => 'ocr_fallback',
                                'char_count'  => mb_strlen($ocrRes['text']),
                                'words_count' => str_word_count($ocrRes['text']),
                                'layout'      => $ocrRes['layout'] ?? [],
                                'confidence'  => $ocrRes['avg_confidence'] ?? 0.85,
                            ];
                            continue;
                        }
                    }
                }

                $pagesData[$idx] = [
                    'page'        => $idx,
                    'text'        => $pText,
                    'method'      => 'embedded',
                    'char_count'  => mb_strlen($pText),
                    'words_count' => str_word_count($pText),
                    'layout'      => [],
                    'confidence'  => 0.98,
                ];
            }
        }

        // Clean up temporary rendered images
        foreach ($renderedImages as $img) {
            if (file_exists($img)) {
                @unlink($img);
            }
        }

        // Combine full text
        $fullTextParts = [];
        foreach ($pagesData as $pNum => $pData) {
            $fullTextParts[] = "--- Page {$pNum} ---\n" . trim($pData['text']);
        }
        $fullText = implode("\n\n", $fullTextParts);

        $languages = $this->detectLanguages($fullText);

        return [
            'document_type'      => 'pdf',
            'is_scanned'         => $isScanned,
            'pages_count'        => count($pagesData),
            'total_pages'        => $totalPages,
            'target_page'        => 'all',
            'pages'              => $pagesData,
            'full_text'          => $fullText,
            'languages_detected' => $languages,
        ];
    }

    /**
     * Process Image document (PNG, JPG, JPEG)
     */
    public function extractFromImage(string $filePath): array {
        // Preprocess image for OCR (contrast enhancement, grayscale, orientation fix)
        $preprocessedPath = $this->preprocessImage($filePath);
        $fileToOcr = $preprocessedPath ?: $filePath;

        try {
            $ocrResult = $this->runTesseractOcr($fileToOcr);
        } finally {
            if ($preprocessedPath && file_exists($preprocessedPath)) {
                @unlink($preprocessedPath);
            }
        }

        $text = $ocrResult['text'];
        $languages = $this->detectLanguages($text);

        $pagesData = [
            1 => [
                'page'        => 1,
                'text'        => $text,
                'method'      => 'ocr',
                'char_count'  => mb_strlen($text),
                'words_count' => str_word_count($text),
                'layout'      => $ocrResult['layout'] ?? [],
                'confidence'  => $ocrResult['avg_confidence'] ?? 0.88,
            ]
        ];

        return [
            'document_type'      => 'image',
            'is_scanned'         => true,
            'pages_count'        => 1,
            'total_pages'        => 1,
            'target_page'        => 1,
            'pages'              => $pagesData,
            'full_text'          => $text,
            'languages_detected' => $languages,
        ];
    }

    /**
     * Preprocess image for high OCR accuracy:
     * Orientation detection/correction, grayscale conversion, contrast enhancement
     */
    private function preprocessImage(string $sourcePath): ?string {
        if (!extension_loaded('gd')) {
            return null;
        }

        $imageInfo = @getimagesize($sourcePath);
        if (!$imageInfo) {
            return null;
        }

        $mime = $imageInfo['mime'] ?? '';
        $srcImage = match ($mime) {
            'image/jpeg', 'image/pjpeg', 'image/jpg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            default => null,
        };

        if (!$srcImage) {
            return null;
        }

        // Check EXIF orientation if JPEG
        if (function_exists('exif_read_data') && ($mime === 'image/jpeg' || $mime === 'image/jpg')) {
            $exif = @exif_read_data($sourcePath);
            if (!empty($exif['Orientation'])) {
                $srcImage = match ((int)$exif['Orientation']) {
                    3 => imagerotate($srcImage, 180, 0),
                    6 => imagerotate($srcImage, -90, 0),
                    8 => imagerotate($srcImage, 90, 0),
                    default => $srcImage,
                };
            }
        }

        // Grayscale conversion
        imagefilter($srcImage, IMG_FILTER_GRAYSCALE);

        // Contrast enhancement
        imagefilter($srcImage, IMG_FILTER_CONTRAST, -15);

        // Mild sharpening
        $matrix = [
            [-1, -1, -1],
            [-1, 16, -1],
            [-1, -1, -1],
        ];
        imageconvolution($srcImage, $matrix, 8, 0);

        $tempOut = $this->tempDir . '/prep_' . bin2hex(random_bytes(8)) . '.png';
        imagepng($srcImage, $tempOut);
        imagedestroy($srcImage);

        return $tempOut;
    }

    /**
     * Render PDF pages to images using pypdfium2 or pdftoppm
     */
    private function renderPdfToImages(string $pdfPath): array {
        $prefix = 'rend_' . bin2hex(random_bytes(6));
        $outputDir = $this->tempDir;

        // Try pypdfium2 first (high speed, accurate 300 DPI)
        if (file_exists($this->pythonBin)) {
            $cmd = sprintf(
                '"%s" -m pypdfium2_cli render --output %s --prefix %s --scale 3 %s',
                $this->pythonBin,
                escapeshellarg($outputDir),
                escapeshellarg($prefix),
                escapeshellarg($pdfPath)
            );

            $res = $this->executeCommand($cmd);
            if ($res['code'] === 0) {
                $pattern = $outputDir . '/' . $prefix . '*.jpg';
                $files = glob($pattern);
                if (!empty($files)) {
                    // Sort by page number naturally
                    natsort($files);
                    return array_values($files);
                }
            }
        }

        // Fallback to pdftoppm if available
        $pdftoppmBin = $this->popplerBinDir . '\pdftoppm.exe';
        if (file_exists($pdftoppmBin)) {
            $cmd = sprintf(
                '"%s" -png -r 200 %s %s/%s',
                $pdftoppmBin,
                escapeshellarg($pdfPath),
                escapeshellarg($outputDir),
                $prefix
            );

            $res = $this->executeCommand($cmd, $this->popplerBinDir);
            if ($res['code'] === 0) {
                $pattern = $outputDir . '/' . $prefix . '*.png';
                $files = glob($pattern);
                if (!empty($files)) {
                    natsort($files);
                    return array_values($files);
                }
            }
        }

        return [];
    }

    /**
     * Render a single PDF page to image
     */
    private function renderPdfPageToImage(string $pdfPath, int $pageNum): ?string {
        $prefix = 'rend_p' . $pageNum . '_' . bin2hex(random_bytes(6));
        $outputDir = $this->tempDir;

        if (file_exists($this->pythonBin)) {
            $cmd = sprintf(
                '"%s" -m pypdfium2_cli render --pages %d --output %s --prefix %s --scale 3 %s',
                $this->pythonBin,
                $pageNum,
                escapeshellarg($outputDir),
                escapeshellarg($prefix),
                escapeshellarg($pdfPath)
            );

            $res = $this->executeCommand($cmd);
            if ($res['code'] === 0) {
                $pattern = $outputDir . '/' . $prefix . '*.jpg';
                $files = glob($pattern);
                if (!empty($files)) {
                    return $files[0];
                }
            }
        }

        // Fallback to pdftoppm if available
        $pdftoppmBin = $this->popplerBinDir . '\pdftoppm.exe';
        if (file_exists($pdftoppmBin)) {
            $cmd = sprintf(
                '"%s" -png -r 200 -f %d -l %d %s %s/%s',
                $pdftoppmBin,
                $pageNum,
                $pageNum,
                escapeshellarg($pdfPath),
                escapeshellarg($outputDir),
                $prefix
            );

            $res = $this->executeCommand($cmd, $this->popplerBinDir);
            if ($res['code'] === 0) {
                $pattern = $outputDir . '/' . $prefix . '*.png';
                $files = glob($pattern);
                if (!empty($files)) {
                    return $files[0];
                }
            }
        }

        return null;
    }

    /**
     * Run Tesseract OCR on an image file with English + Gujarati language support
     */
    private function runTesseractOcr(string $imagePath): array {
        $outBase = $this->tempDir . '/ocr_' . bin2hex(random_bytes(8));
        
        // 1. Text extraction pass
        $cmdText = sprintf(
            '"%s" %s %s -l eng+guj --oem 1 --psm 3',
            $this->tesseractBin,
            escapeshellarg($imagePath),
            escapeshellarg($outBase)
        );

        $res = $this->executeCommand($cmdText);
        $txtFile = $outBase . '.txt';
        $text = '';
        if (file_exists($txtFile)) {
            $text = (string)file_get_contents($txtFile);
            @unlink($txtFile);
        }

        // 2. TSV pass for layout and word coordinates
        $cmdTsv = sprintf(
            '"%s" %s %s tsv -l eng+guj --oem 1 --psm 3',
            $this->tesseractBin,
            escapeshellarg($imagePath),
            escapeshellarg($outBase)
        );

        $this->executeCommand($cmdTsv);
        $tsvFile = $outBase . '.tsv';
        $layout = [];
        $confidences = [];

        if (file_exists($tsvFile)) {
            $lines = file($tsvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines && count($lines) > 1) {
                $header = str_getcsv(array_shift($lines), "\t");
                foreach ($lines as $line) {
                    $row = str_getcsv($line, "\t");
                    if (count($row) >= 12) {
                        $wordText = trim($row[11] ?? '');
                        $conf = (float)($row[10] ?? 0);
                        if ($wordText !== '' && $conf >= 0) {
                            $confidences[] = $conf;
                            $layout[] = [
                                'text'   => $wordText,
                                'left'   => (int)$row[6],
                                'top'    => (int)$row[7],
                                'width'  => (int)$row[8],
                                'height' => (int)$row[9],
                                'conf'   => $conf / 100.0,
                            ];
                        }
                    }
                }
            }
            @unlink($tsvFile);
        }

        $avgConfidence = !empty($confidences) ? (array_sum($confidences) / count($confidences)) / 100.0 : 0.85;

        return [
            'text'           => $text,
            'layout'         => $layout,
            'avg_confidence' => round($avgConfidence, 3),
        ];
    }

    /**
     * Detect if text contains Gujarati, English, or both
     */
    private function detectLanguages(string $text): array {
        $languages = [];

        // Gujarati Unicode block: \x{0A80}-\x{0AFF}
        if (preg_match('/[\x{0A80}-\x{0AFF}]/u', $text)) {
            $languages[] = 'Gujarati';
        }

        // English / Latin alphabet
        if (preg_match('/[a-zA-Z]/', $text)) {
            $languages[] = 'English';
        }

        return !empty($languages) ? $languages : ['Unknown'];
    }
}
