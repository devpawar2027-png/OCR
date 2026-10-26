<?php
/**
 * Main Application Interface - Universal Dynamic Document Text Extractor
 * Two-panel layout: Dynamic Form & Real-time Document Preview with Multi-View Tabs
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

startSecureSession();
$csrfToken = getCsrfToken();

$record = null;
$recordId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

// If an ID is requested, fetch from MySQL database or storage/records/
if ($recordId && $recordId > 0) {
    try {
        $pdo = getDbConnection();
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT * FROM extracted_documents WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $recordId]);
            $record = $stmt->fetch();
        }

        if (!$record) {
            $recFile = __DIR__ . "/storage/records/record_{$recordId}.json";
            if (file_exists($recFile)) {
                $record = json_decode((string)file_get_contents($recFile), true);
            }
        }
    } catch (Exception $e) {
        error_log("Failed to load document #{$recordId}: " . $e->getMessage());
    }
}

$initialDocJson = null;
if ($record) {
    $activeJson = !empty($record['edited_json']) ? $record['edited_json'] : $record['extracted_json'];
    $dataParsed = is_string($activeJson) ? json_decode($activeJson, true) : $activeJson;

    $initialDocJson = [
        'success'         => true,
        'record_id'       => (int)$record['id'],
        'original_name'   => $record['filename'],
        'stored_filename' => $record['file_path'],
        'file_type'       => $record['file_type'],
        'is_pdf'          => ($record['file_type'] === 'application/pdf'),
        'pages_count'     => (int)($record['pages_count'] ?? 1),
        'view_url'        => 'api/view-file.php?id=' . (int)$record['id'],
        'raw_text'        => $record['raw_text'] ?? '',
        'data'            => $dataParsed,
    ];
}
?>
<!DOCTYPE html>
<html lang="gu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <title>Universal Document Text Extractor & Dynamic Form Builder</title>
    <meta name="description" content="Production-ready document text extraction system with dynamic form generation, layout-aware PDF & Tesseract OCR, and multi-view inspection.">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Noto+Sans+Gujarati:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Master CSS & Dynamic Extractor Additions -->
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/extractor.css" rel="stylesheet">
</head>
<body class="bg-slate-100">

<!-- Top Navigation Bar -->
<header class="app-navbar sticky-top">
    <div class="container-fluid px-3 px-lg-4">
        <div class="d-flex align-items-center justify-content-between py-2">
            <!-- Brand Logo -->
            <a href="index.php" class="brand-box text-decoration-none d-flex align-items-center">
                <div class="brand-icon me-2">
                    <i class="bi bi-cpu-fill"></i>
                </div>
                <div>
                    <div class="brand-title">Universal Document Text Extractor</div>
                    <div class="brand-sub">AI &amp; OCR Dynamic Form Engine &bull; Layout-Aware English + Gujarati</div>
                </div>
            </a>

            <!-- Navigation Links & Status -->
            <div class="d-flex align-items-center gap-2 gap-md-3">
                <div class="d-flex align-items-center gap-2">
                    <a href="index.php" class="btn btn-sm btn-action-new shadow-sm">
                        <i class="bi bi-plus-circle me-1"></i> New Document
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="workspace-container">
    <div class="workspace-row">

        <!-- ========================================== -->
        <!-- LEFT COLUMN: DYNAMIC FORM (~45% width)     -->
        <!-- ========================================== -->
        <div class="form-workspace-col">
            <div class="form-card">
                <!-- Form Card Header -->
                <div class="form-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="form-card-title">
                            <i class="bi bi-ui-checks-grid text-primary"></i> Document Extractor &amp; Form
                        </h2>
                        <?php if ($record): ?>
                            <span id="recordStatusBadge" class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="bi bi-pencil-fill me-1"></i> Loaded Record #<?= (int)$record['id'] ?>
                            </span>
                        <?php else: ?>
                            <span id="recordStatusBadge" class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                <i class="bi bi-asterisk me-1"></i> Ready for Upload
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Upload Section Box -->
                <div class="p-3 border-bottom bg-white">
                    <div class="upload-section-box">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="small fw-bold text-dark">
                                <i class="bi bi-cloud-arrow-up text-primary me-1"></i> Upload Document (PDF / Image)
                            </span>
                            <span class="badge bg-light text-muted border smaller">PDF, PNG, JPG &bull; Max 25MB</span>
                        </div>

                        <!-- Drag & Drop Zone -->
                        <div id="uploadDropzone" class="upload-dropzone p-3 text-center <?= $record ? 'd-none' : '' ?>">
                            <div class="upload-icon mb-1">
                                <i class="bi bi-file-earmark-arrow-up-fill text-primary" style="font-size: 1.8rem;"></i>
                            </div>
                            <div class="small fw-semibold text-slate-800">
                                Drag &amp; drop document here, or <span class="text-primary text-decoration-underline">browse file</span>
                            </div>
                            <div class="smaller text-muted mt-1">
                                Text-based PDFs, Scanned PDFs, and Gujarati/English document images
                            </div>
                            <input type="file" id="documentFileInput" class="d-none" accept=".pdf,.png,.jpg,.jpeg">
                        </div>

                        <!-- Upload Progress Bar -->
                        <div id="uploadProgressBarContainer" class="d-none my-2">
                            <div class="d-flex align-items-center justify-content-between small text-muted mb-1">
                                <span id="uploadProgressLabel"><i class="bi bi-arrow-repeat spin-icon me-1"></i> Analyzing document...</span>
                                <span id="uploadProgressPercent">0%</span>
                            </div>
                            <div class="progress" style="height: 6px;">
                                <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%"></div>
                            </div>
                        </div>

                        <!-- Uploaded File Summary Card -->
                        <div id="uploadedFileCard" class="uploaded-file-card border rounded p-2 d-flex align-items-center justify-content-between <?= $record ? '' : 'd-none' ?>">
                            <div class="d-flex align-items-center gap-2 overflow-hidden">
                                <div class="file-badge-icon">
                                    <i class="bi bi-file-earmark-check-fill text-success fs-5"></i>
                                </div>
                                <div class="text-truncate">
                                    <div id="uploadedFileName" class="small fw-bold text-dark text-truncate">
                                        <?= $record ? e($record['filename']) : '' ?>
                                    </div>
                                    <div id="uploadedFileMeta" class="smaller text-muted">
                                        <?= $record ? e($record['file_type']) . ' • ' . (int)$record['pages_count'] . ' pages' : '' ?>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <button type="button" class="btn btn-xs btn-outline-danger" id="removeUploadedFileBtn" title="Remove document and reset">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div id="uploadErrorMessage" class="text-danger small mt-2 d-none"></div>
                    </div>
                </div>

                <!-- Document Metadata Bar -->
                <div id="docMetaBar" class="doc-meta-bar <?= $record ? '' : 'd-none' ?>">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="docTypePill" class="doc-type-pill">
                            <i class="bi bi-file-earmark-text-fill"></i> <?= $record ? e($record['document_type']) : 'Document' ?>
                        </span>
                        <span id="docLangPill" class="doc-lang-pill">
                            <i class="bi bi-translate me-1"></i> <?= $record ? e($record['language']) : 'English' ?>
                        </span>
                        <span id="docPagePill" class="doc-page-pill">
                            <i class="bi bi-files me-1"></i> <?= $record ? (int)$record['pages_count'] : 1 ?> Pages
                        </span>
                    </div>
                    <div>
                        <button type="button" class="btn btn-xs btn-outline-primary" id="reextractBtn" title="Re-run deep AI layout extraction">
                            <i class="bi bi-arrow-repeat me-1"></i> Re-Extract
                        </button>
                    </div>
                </div>

                <!-- Gujarati Quick Number Keypad Helper -->
                <div class="px-3 pt-2 pb-1 bg-white border-bottom">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="small text-muted fw-semibold">Gujarati Digits (ગુજરાતી અંકો):</span>
                        <small class="text-secondary opacity-75">Click to insert into focused field</small>
                    </div>
                    <div class="guj-keypad mb-1">
                        <?php foreach (['૦', '૧', '૨', '૩', '૪', '૫', '૬', '૭', '૮', '૯', '/', '-', '.'] as $c): ?>
                            <span class="guj-chip" title="Insert <?= $c ?>"><?= $c ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Multi-View Tabs Navigation (Extracted Data, Layout View, Plain Text, JSON Data, Compare) -->
                <ul class="nav nav-tabs extractor-tabs" id="extractorTabNav" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabExtractedData" type="button">
                            <i class="bi bi-ui-checks me-1 text-primary"></i> Extracted Data
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLayoutView" type="button">
                            <i class="bi bi-grid-1x2 me-1 text-info"></i> Layout View
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPlainText" type="button">
                            <i class="bi bi-file-text me-1 text-secondary"></i> Plain Text
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabJsonData" type="button">
                            <i class="bi bi-code-square me-1 text-success"></i> JSON Data
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCompare" type="button">
                            <i class="bi bi-arrow-left-right me-1 text-warning"></i> Compare
                            <span id="compareBadge" class="badge bg-secondary-subtle text-secondary ms-1">0</span>
                        </button>
                    </li>
                </ul>

                <!-- Scrollable Form Card Body -->
                <div class="form-card-body p-3">
                    <div class="tab-content" id="extractorTabContent">
                        
                        <!-- TAB 1: Extracted Data (The dynamic form) -->
                        <div class="tab-pane fade show active" id="tabExtractedData" role="tabpanel">
                            <div id="dynamicFormContainer">
                                <div class="text-center py-5 text-muted">
                                    <i class="bi bi-file-earmark-arrow-up display-5 d-block mb-3 text-secondary opacity-50"></i>
                                    <h5 class="fw-semibold text-slate-700">No Document Uploaded</h5>
                                    <p class="small text-muted mb-0">Upload any PDF or image above to dynamically generate its editable form.</p>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: Layout View -->
                        <div class="tab-pane fade" id="tabLayoutView" role="tabpanel">
                            <div class="alert alert-info py-2 px-3 small mb-3">
                                <i class="bi bi-info-circle-fill me-1"></i> Interactive document layout view. Click any token to jump directly to its field in the form.
                            </div>
                            <div id="layoutBlocksContainer">
                                <div class="text-center py-4 text-muted small">No layout data available.</div>
                            </div>
                        </div>

                        <!-- TAB 3: Plain Text -->
                        <div class="tab-pane fade" id="tabPlainText" role="tabpanel">
                            <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                                <ul class="nav nav-pills nav-pills-sm flex-nowrap" id="plainTextPageNav"></ul>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="text" id="plainTextSearch" class="form-control form-control-sm" placeholder="Filter text..." style="max-width: 180px;">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="copyPlainTextBtn">
                                        <i class="bi bi-clipboard me-1"></i> Copy
                                    </button>
                                </div>
                            </div>
                            <pre id="plainTextContent" class="viewer-pre mb-0"></pre>
                        </div>

                        <!-- TAB 4: JSON Data -->
                        <div class="tab-pane fade" id="tabJsonData" role="tabpanel">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="small text-muted fw-semibold">Live Form Schema &amp; Data Contract:</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="copyJsonBtn">
                                    <i class="bi bi-clipboard me-1"></i> Copy JSON
                                </button>
                            </div>
                            <pre id="jsonDataPre" class="viewer-pre mb-0"></pre>
                        </div>

                        <!-- TAB 5: Compare -->
                        <div class="tab-pane fade" id="tabCompare" role="tabpanel">
                            <div class="alert alert-light border py-2 px-3 small mb-3">
                                <i class="bi bi-diff me-1 text-primary"></i> Side-by-side diff between original recognized OCR values and your current edits.
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm table-hover align-middle mb-0 compare-table">
                                    <thead class="table-light sticky-top small">
                                        <tr>
                                            <th style="width: 25%;">Section</th>
                                            <th style="width: 25%;">Field</th>
                                            <th style="width: 25%;">Original OCR Value</th>
                                            <th style="width: 25%;">Current Value</th>
                                            <th style="width: 10%;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="compareTableBody">
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-3 small">No extracted document loaded.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Form Action Buttons Toolbar -->
                <div class="form-actions-bar">
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-save-record" id="saveChangesBtn">
                            <i class="bi bi-cloud-check-fill me-1"></i> Save Changes
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="resetChangesBtn" title="Reset all fields to original OCR extraction">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                        </button>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <!-- Export Dropdown -->
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-download me-1"></i> Export Data
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                                <li>
                                    <a class="dropdown-item" href="#" id="exportJsonBtn">
                                        <i class="bi bi-filetype-json text-success me-2"></i> Export as JSON
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="#" id="exportCsvBtn">
                                        <i class="bi bi-filetype-csv text-primary me-2"></i> Export as CSV (Excel UTF-8)
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="#" id="exportTxtBtn">
                                        <i class="bi bi-file-earmark-text text-secondary me-2"></i> Export as Plain Text
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- RIGHT COLUMN: LIVE DOCUMENT PREVIEW (~55% width) -->
        <!-- ============================================== -->
        <div class="preview-workspace-col">
            <div class="preview-card">
                <!-- Preview Toolbar Header -->
                <div class="preview-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="preview-title" id="previewTitle">
                            <i class="bi bi-file-earmark-richtext-fill text-danger"></i> Original Document Preview
                        </h2>
                    </div>

                    <!-- Zoom & View Action Buttons -->
                    <div class="d-flex align-items-center gap-1">
                        <div class="btn-group btn-group-sm me-2" role="group" aria-label="Zoom controls">
                            <button type="button" class="btn btn-outline-secondary" id="zoomFitBtn" title="Fit to width">Fit</button>
                            <button type="button" class="btn btn-outline-secondary" id="zoom90Btn" title="90% Scale">90%</button>
                            <button type="button" class="btn btn-outline-secondary active" id="zoom100Btn" title="100% Scale">100%</button>
                            <button type="button" class="btn btn-outline-secondary" id="zoom125Btn" title="125% Scale">125%</button>
                        </div>
                    </div>
                </div>

                <!-- PDF Page Selection Toolbar (Visible when PDF document is loaded) -->
                <div id="pdfControlsBar" class="preview-controls-bar border-bottom px-3 py-1 bg-light d-flex align-items-center justify-content-between gap-2 flex-wrap d-none">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="small text-secondary fw-semibold">Pages:</span>
                        <div class="btn-group btn-group-sm" role="group" id="pdfPageModeGroup" aria-label="PDF Page Mode">
                            <button type="button" class="btn btn-outline-secondary active" data-mode="all">All Pages</button>
                            <button type="button" class="btn btn-outline-secondary" data-mode="single">Single Page</button>
                            <button type="button" class="btn btn-outline-secondary" data-mode="range">Page Range</button>
                            <button type="button" class="btn btn-outline-secondary" data-mode="custom">Custom</button>
                        </div>

                        <!-- Single Page Navigation -->
                        <div id="pdfSingleNavContainer" class="d-none align-items-center gap-1">
                            <button type="button" class="btn btn-xs btn-outline-secondary" id="pdfPrevPageBtn" title="Previous Page">
                                <i class="bi bi-chevron-left"></i>
                            </button>
                            <div class="d-flex align-items-center gap-1">
                                <span class="small text-muted">Page</span>
                                <input type="number" id="pdfPageNumInput" class="form-control form-control-sm text-center px-1" style="width: 50px; height: 26px;" min="1" value="1">
                                <span class="small text-muted">of <strong id="pdfTotalPagesDisplay">1</strong></span>
                            </div>
                            <button type="button" class="btn btn-xs btn-outline-secondary" id="pdfNextPageBtn" title="Next Page">
                                <i class="bi bi-chevron-right"></i>
                            </button>
                        </div>

                        <!-- Range Navigation -->
                        <div id="pdfRangeNavContainer" class="d-none align-items-center gap-1">
                            <span class="small text-muted">Range:</span>
                            <input type="text" id="pdfRangeInput" class="form-control form-control-sm px-2" style="width: 75px; height: 26px;" placeholder="1-2">
                            <button type="button" class="btn btn-xs btn-outline-primary" id="pdfApplyRangeBtn">Apply</button>
                        </div>

                        <!-- Custom Navigation -->
                        <div id="pdfCustomNavContainer" class="d-none align-items-center gap-1">
                            <span class="small text-muted">Pages:</span>
                            <input type="text" id="pdfCustomInput" class="form-control form-control-sm px-2" style="width: 90px; height: 26px;" placeholder="1, 3">
                            <button type="button" class="btn btn-xs btn-outline-primary" id="pdfApplyCustomBtn">Apply</button>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <span id="pdfSelectionBadge" class="badge bg-white text-dark border shadow-xs py-1 px-2 small">All Pages</span>
                    </div>
                </div>

                <!-- Preview Viewport -->
                <div class="preview-viewport" id="previewViewport">
                    <!-- Empty State Placeholder -->
                    <div id="emptyPreviewPlaceholder" class="text-center py-5 text-muted <?= $record ? 'd-none' : '' ?>">
                        <i class="bi bi-file-earmark-image display-4 d-block mb-3 text-secondary opacity-50"></i>
                        <h6 class="fw-semibold text-slate-700">No Document Selected</h6>
                        <p class="small text-muted mb-0">Upload a PDF or image on the left to preview the original file here.</p>
                    </div>

                    <!-- PDF Pages Render List (Stacked canvases) -->
                    <div id="uploadedPdfContainer" class="w-100 d-none flex-column align-items-center" style="gap: 16px;">
                        <div id="pdfPagesRenderList" class="d-flex flex-column align-items-center gap-3 w-100"></div>
                    </div>

                    <!-- Image Document Container -->
                    <div id="uploadedImageContainer" class="w-100 d-none text-center p-2">
                        <img id="uploadedImageEl" src="" alt="Uploaded Document Preview" class="uploaded-image-preview shadow rounded">
                    </div>
                </div>
            </div>
        </div>

    </div>
</main>

<!-- Bootstrap JS & PDF.js Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/lib/pdfjs/pdf.min.js"></script>

<?php if ($initialDocJson): ?>
<script>
window.__INITIAL_DOCUMENT__ = <?= json_encode($initialDocJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php endif; ?>

<!-- Universal Extractor App Logic -->
<script src="assets/js/extractor.js"></script>

</body>
</html>
