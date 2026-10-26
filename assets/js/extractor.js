/**
 * Universal Dynamic Document Text Extractor
 * Complete Client-Side Engine: Dynamic Form Generation, PDF.js Rendering,
 * Real-time Multi-View Tabs, Live Comparison, and Export Handling.
 */

'use strict';

class UniversalExtractorApp {
    constructor() {
        this.currentRecord = null;
        this.currentData = null; // Normalized dynamic schema
        this.originalData = null; // Snapshot of original extraction for diff
        this.rawText = '';
        this.currentScale = 1.0;
        this.pdfDoc = null;
        this.pdfPageMode = 'all'; // 'all', 'single', 'range', 'custom'
        this.pdfCurrentPage = 1;
        this.pdfTotalPages = 1;
        this.extractedPage = 'all';
        this.currentPdfUrl = '';
        this.activeInput = null;

        this.initDomReferences();
        this.initEventListeners();
        this.initPdfJs();

        // Check if initial document is provided by PHP backend
        if (window.__INITIAL_DOCUMENT__) {
            this.loadInitialDocument(window.__INITIAL_DOCUMENT__);
        }
    }

    initDomReferences() {
        // Upload & Dropzone
        this.dropzone = document.getElementById('uploadDropzone');
        this.fileInput = document.getElementById('documentFileInput');
        this.uploadProgressContainer = document.getElementById('uploadProgressBarContainer');
        this.uploadProgressBar = document.getElementById('uploadProgressBar');
        this.uploadProgressPercent = document.getElementById('uploadProgressPercent');
        this.uploadProgressLabel = document.getElementById('uploadProgressLabel');
        this.uploadedFileCard = document.getElementById('uploadedFileCard');
        this.uploadErrorMessage = document.getElementById('uploadErrorMessage');
        this.removeFileBtn = document.getElementById('removeUploadedFileBtn');

        // Document Metadata Elements
        this.docMetaBar = document.getElementById('docMetaBar');
        this.docTypePill = document.getElementById('docTypePill');
        this.docLangPill = document.getElementById('docLangPill');
        this.docPagePill = document.getElementById('docPagePill');
        this.reextractBtn = document.getElementById('reextractBtn');

        // Tab Content Containers
        this.dynamicFormContainer = document.getElementById('dynamicFormContainer');
        this.layoutBlocksContainer = document.getElementById('layoutBlocksContainer');
        this.plainTextContent = document.getElementById('plainTextContent');
        this.plainTextPageNav = document.getElementById('plainTextPageNav');
        this.plainTextSearch = document.getElementById('plainTextSearch');
        this.jsonDataPre = document.getElementById('jsonDataPre');
        this.copyJsonBtn = document.getElementById('copyJsonBtn');
        this.copyPlainTextBtn = document.getElementById('copyPlainTextBtn');

        // Action Toolbar Buttons
        this.saveChangesBtn = document.getElementById('saveChangesBtn');
        this.exportJsonBtn = document.getElementById('exportJsonBtn');
        this.exportCsvBtn = document.getElementById('exportCsvBtn');
        this.exportTxtBtn = document.getElementById('exportTxtBtn');
        this.resetChangesBtn = document.getElementById('resetChangesBtn');

        // Preview Elements
        this.previewViewport = document.getElementById('previewViewport');
        this.pdfControlsBar = document.getElementById('pdfControlsBar');
        this.uploadedPdfContainer = document.getElementById('uploadedPdfContainer');
        this.pdfPagesRenderList = document.getElementById('pdfPagesRenderList');
        this.uploadedImageContainer = document.getElementById('uploadedImageContainer');
        this.uploadedImageEl = document.getElementById('uploadedImageEl');
        this.emptyPreviewPlaceholder = document.getElementById('emptyPreviewPlaceholder');

        // Preview Zoom Controls
        this.zoomFitBtn = document.getElementById('zoomFitBtn');
        this.zoom90Btn = document.getElementById('zoom90Btn');
        this.zoom100Btn = document.getElementById('zoom100Btn');
        this.zoom125Btn = document.getElementById('zoom125Btn');

        // PDF Navigation Controls
        this.pdfPageModeGroup = document.getElementById('pdfPageModeGroup');
        this.pdfRangeNavContainer = document.getElementById('pdfRangeNavContainer');
        this.pdfCustomNavContainer = document.getElementById('pdfCustomNavContainer');
        this.pdfRangeInput = document.getElementById('pdfRangeInput');
        this.pdfApplyRangeBtn = document.getElementById('pdfApplyRangeBtn');
        this.pdfCustomInput = document.getElementById('pdfCustomInput');
        this.pdfApplyCustomBtn = document.getElementById('pdfApplyCustomBtn');
        this.pdfSelectionBadge = document.getElementById('pdfSelectionBadge');

        // Bottom Footer Page Navigation Controls
        this.previewCardFooter = document.getElementById('previewCardFooter');
        this.footerPdfPageSelect = document.getElementById('footerPdfPageSelect');
        this.footerPdfPrevBtn = document.getElementById('footerPdfPrevBtn');
        this.footerPdfNextBtn = document.getElementById('footerPdfNextBtn');
        this.footerPdfPageBadge = document.getElementById('footerPdfPageBadge');

        // Request sequence counter and abort controller
        this.activeExtractionRequestId = 0;
        this.currentAbortController = null;
    }

    initEventListeners() {
        // Drag and Drop
        if (this.dropzone) {
            ['dragenter', 'dragover'].forEach(evt => {
                this.dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.dropzone.classList.add('dragover');
                });
            });

            ['dragleave', 'drop'].forEach(evt => {
                this.dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    this.dropzone.classList.remove('dragover');
                });
            });

            this.dropzone.addEventListener('drop', (e) => {
                const files = e.dataTransfer.files;
                if (files && files.length > 0) {
                    this.handleFileSelected(files[0]);
                }
            });

            this.dropzone.addEventListener('click', () => {
                if (this.fileInput) this.fileInput.click();
            });
        }

        if (this.fileInput) {
            this.fileInput.addEventListener('change', () => {
                if (this.fileInput.files && this.fileInput.files.length > 0) {
                    this.handleFileSelected(this.fileInput.files[0]);
                }
            });
        }

        if (this.removeFileBtn) {
            this.removeFileBtn.addEventListener('click', () => this.resetWorkspace());
        }

        if (this.reextractBtn) {
            this.reextractBtn.addEventListener('click', () => {
                if (this.currentRecord && this.currentRecord.record_id) {
                    const target = (this.pdfPageMode === 'single') ? (this.pdfCurrentPage || 1) : 'all';
                    this.reextractDocument(this.currentRecord.record_id, target);
                }
            });
        }

        // Save & Export
        if (this.saveChangesBtn) {
            this.saveChangesBtn.addEventListener('click', () => this.saveChanges());
        }

        if (this.exportJsonBtn) {
            this.exportJsonBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.exportData('json');
            });
        }

        if (this.exportCsvBtn) {
            this.exportCsvBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.exportData('csv');
            });
        }

        if (this.exportTxtBtn) {
            this.exportTxtBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.exportData('txt');
            });
        }

        if (this.resetChangesBtn) {
            this.resetChangesBtn.addEventListener('click', () => this.resetFormToOriginal());
        }

        // Copy buttons
        if (this.copyJsonBtn) {
            this.copyJsonBtn.addEventListener('click', () => this.copyToClipboard(this.jsonDataPre.textContent, 'JSON copied!'));
        }

        if (this.copyPlainTextBtn) {
            this.copyPlainTextBtn.addEventListener('click', () => this.copyToClipboard(this.plainTextContent.textContent, 'Plain text copied!'));
        }

        // Plain Text Search
        if (this.plainTextSearch) {
            this.plainTextSearch.addEventListener('input', () => this.filterPlainText(this.plainTextSearch.value));
        }

        // Zoom Controls
        if (this.zoomFitBtn) this.zoomFitBtn.addEventListener('click', () => this.setZoom('fit'));
        if (this.zoom90Btn) this.zoom90Btn.addEventListener('click', () => this.setZoom(0.9));
        if (this.zoom100Btn) this.zoom100Btn.addEventListener('click', () => this.setZoom(1.0));
        if (this.zoom125Btn) this.zoom125Btn.addEventListener('click', () => this.setZoom(1.25));

        // PDF Page Mode Toggle & Navigation
        if (this.pdfPageModeGroup) {
            this.pdfPageModeGroup.querySelectorAll('button').forEach(btn => {
                btn.addEventListener('click', () => {
                    const mode = btn.getAttribute('data-mode');
                    if (mode === 'all') {
                        this.selectAndExtractPage('all');
                    } else if (mode === 'single') {
                        this.selectAndExtractPage(this.pdfCurrentPage || 1);
                    } else {
                        this.pdfPageModeGroup.querySelectorAll('button').forEach(b => b.classList.remove('active'));
                        btn.classList.add('active');
                        this.setPdfPageMode(mode);
                    }
                });
            });
        }

        // Bottom Footer PDF Navigation Controls
        if (this.footerPdfPageSelect) {
            this.footerPdfPageSelect.addEventListener('change', () => {
                const val = this.footerPdfPageSelect.value;
                if (val === 'all') {
                    this.selectAndExtractPage('all');
                } else {
                    const p = parseInt(val, 10);
                    if (!isNaN(p)) {
                        this.selectAndExtractPage(p);
                    }
                }
            });
        }

        if (this.footerPdfPrevBtn) {
            this.footerPdfPrevBtn.addEventListener('click', () => {
                if (this.pdfCurrentPage > 1) {
                    this.selectAndExtractPage(this.pdfCurrentPage - 1);
                }
            });
        }

        if (this.footerPdfNextBtn) {
            this.footerPdfNextBtn.addEventListener('click', () => {
                if (this.pdfCurrentPage < this.pdfTotalPages) {
                    this.selectAndExtractPage(this.pdfCurrentPage + 1);
                }
            });
        }

        if (this.pdfApplyRangeBtn) {
            this.pdfApplyRangeBtn.addEventListener('click', () => this.applyPdfRange());
        }

        if (this.pdfApplyCustomBtn) {
            this.pdfApplyCustomBtn.addEventListener('click', () => this.applyPdfCustom());
        }

        // Gujarati Keypad Chips delegation
        document.querySelectorAll('.guj-chip').forEach(chip => {
            chip.addEventListener('click', (e) => {
                const char = e.target.textContent.trim();
                this.insertCharIntoActiveInput(char);
            });
        });

        // Tab Switching Hooks
        const tabLinks = document.querySelectorAll('#extractorTabNav button');
        tabLinks.forEach(tab => {
            tab.addEventListener('shown.bs.tab', (e) => {
                const targetId = e.target.getAttribute('data-bs-target');
                if (targetId === '#tabJsonData') {
                    this.updateJsonView();
                } else if (targetId === '#tabLayoutView') {
                    this.updateLayoutView();
                }
            });
        });
    }

    initPdfJs() {
        if (window.pdfjsLib) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/lib/pdfjs/pdf.worker.min.js';
        }
    }

    /* =========================================================================
     * FILE UPLOAD & EXTRACTION PIPELINE
     * ========================================================================= */

    handleFileSelected(file) {
        if (!file) return;

        // Size check (25MB)
        if (file.size > 26214400) {
            this.showError('File exceeds maximum size of 25MB.');
            return;
        }

        const allowed = ['application/pdf', 'image/png', 'image/jpeg', 'image/jpg'];
        if (!allowed.includes(file.type) && !file.name.match(/\.(pdf|png|jpe?g)$/i)) {
            this.showError('Unsupported file type. Please upload a PDF, PNG, or JPG document.');
            return;
        }

        this.clearError();
        this.uploadAndExtract(file);
    }

    uploadAndExtract(file) {
        const formData = new FormData();
        formData.append('document', file);

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrf) {
            formData.append('csrf_token', csrf);
        }

        this.showProgress(true, 'Uploading and analyzing document...');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'api/extract.php', true);

        if (csrf) {
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
        }

        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) {
                const pct = Math.round((e.loaded / e.total) * 60);
                this.updateProgressBar(pct, `Uploading file (${pct}%)...`);
            }
        };

        xhr.onload = () => {
            if (xhr.status >= 200 && xhr.status < 300) {
                this.updateProgressBar(90, 'Processing layout and OCR...');
                try {
                    const res = JSON.parse(xhr.responseText);
                    if (res.success) {
                        this.updateProgressBar(100, 'Complete!');
                        setTimeout(() => {
                            this.showProgress(false);
                            this.onExtractionSuccess(res);
                        }, 400);
                    } else {
                        this.showProgress(false);
                        this.showError(res.message || 'Extraction failed.');
                    }
                } catch (err) {
                    this.showProgress(false);
                    this.showError('Invalid server response during extraction.');
                }
            } else {
                this.showProgress(false);
                let msg = `Extraction server error (${xhr.status}).`;
                try {
                    const errRes = JSON.parse(xhr.responseText);
                    if (errRes.message) msg = errRes.message;
                } catch (_) {}
                this.showError(msg);
            }
        };

        xhr.onerror = () => {
            this.showProgress(false);
            this.showError('Network error connecting to extraction endpoint.');
        };

        xhr.send(formData);
    }

    reextractDocument(recordId, page = null) {
        const isSingle = (page !== null && page !== undefined && page !== 'all');
        const total = this.pdfTotalPages || this.currentRecord?.total_pages || 1;
        const pageLabel = isSingle ? `Page ${page} of ${total}` : 'all pages';
        this.showProgress(true, `Extracting ${pageLabel}...`);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        const bodyData = {
            record_id: recordId,
            force_reextract: true,
            csrf_token: csrf || ''
        };
        if (page !== null && page !== undefined) {
            bodyData.page = page;
        }

        // Abort previous in-flight request to prevent race conditions & out-of-order responses
        if (this.currentAbortController) {
            this.currentAbortController.abort();
        }
        this.currentAbortController = new AbortController();
        const signal = this.currentAbortController.signal;

        this.activeExtractionRequestId = (this.activeExtractionRequestId || 0) + 1;
        const reqId = this.activeExtractionRequestId;

        fetch('api/extract.php', {
            method: 'POST',
            signal: signal,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf || '',
            },
            body: JSON.stringify(bodyData)
        })
        .then(res => res.json())
        .then(res => {
            if (reqId !== this.activeExtractionRequestId) {
                // Ignore stale response from superseded page request
                return;
            }
            this.showProgress(false);
            if (res.success) {
                this.showToast(`Extracted ${pageLabel} successfully.`);
                this.onExtractionSuccess(res);
            } else {
                this.showError(res.message || 'Extraction failed.');
            }
        })
        .catch(err => {
            if (err.name === 'AbortError') {
                return;
            }
            if (reqId !== this.activeExtractionRequestId) return;
            this.showProgress(false);
            this.showError('Failed to communicate with extraction server: ' + err.message);
        });
    }

    onExtractionSuccess(payload) {
        this.currentRecord = payload;
        this.currentData = JSON.parse(JSON.stringify(payload.data));
        this.originalData = JSON.parse(JSON.stringify(payload.data));
        this.rawText = payload.raw_text || '';

        const total = payload.total_pages || payload.pages_count || this.pdfTotalPages || 1;
        this.pdfTotalPages = total;

        const pNum = payload.page_number ?? payload.data?.page_number;
        const reqPages = payload.requested_pages || payload.data?.requested_pages;

        if (pNum === 'all' || !pNum) {
            this.pdfPageMode = 'all';
            this.extractedPage = 'all';
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `All Pages (${total})`;
            }
        } else if (typeof pNum === 'number' || /^\d+$/.test(String(pNum))) {
            this.pdfCurrentPage = parseInt(pNum, 10);
            this.extractedPage = this.pdfCurrentPage;
            this.pdfPageMode = 'single';
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `Page ${this.pdfCurrentPage} of ${total}`;
            }
        } else if (typeof pNum === 'string' && pNum.includes('-')) {
            this.pdfPageMode = 'range';
            this.extractedPage = pNum;
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `Range ${pNum}`;
            }
            if (this.pdfRangeInput) this.pdfRangeInput.value = pNum;
        } else {
            this.pdfPageMode = 'custom';
            this.extractedPage = pNum;
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `Pages: ${pNum}`;
            }
            if (this.pdfCustomInput) this.pdfCustomInput.value = pNum;
        }

        // Synchronize mode buttons & containers
        if (this.pdfPageModeGroup) {
            this.pdfPageModeGroup.querySelectorAll('button').forEach(b => {
                b.classList.toggle('active', b.getAttribute('data-mode') === this.pdfPageMode);
            });
        }
        if (this.pdfRangeNavContainer) this.pdfRangeNavContainer.classList.toggle('d-none', this.pdfPageMode !== 'range');
        if (this.pdfCustomNavContainer) this.pdfCustomNavContainer.classList.toggle('d-none', this.pdfPageMode !== 'custom');

        // Update Bottom Footer Selector
        this.updateFooterPageSelector();

        // Display uploaded file card & hide dropzone
        if (this.dropzone) this.dropzone.classList.add('d-none');
        if (this.uploadedFileCard) {
            this.uploadedFileCard.classList.remove('d-none');
            const nameEl = document.getElementById('uploadedFileName');
            const metaEl = document.getElementById('uploadedFileMeta');
            if (nameEl) nameEl.textContent = payload.original_name;
            if (metaEl) {
                let pageDesc = `${total} ${total > 1 ? 'pages' : 'page'}`;
                if (pNum && pNum !== 'all') {
                    if (typeof pNum === 'number' || /^\d+$/.test(String(pNum))) {
                        pageDesc = `Page ${pNum} of ${total}`;
                    } else if (String(pNum).includes('-')) {
                        pageDesc = `Range ${pNum} of ${total}`;
                    } else {
                        pageDesc = `Pages: ${pNum} (of ${total})`;
                    }
                }
                metaEl.textContent = `${payload.is_pdf ? 'PDF Document' : 'Image'} • ${pageDesc}`;
            }
        }

        // Update Document Metadata Bar
        this.updateDocMetadataBar(this.currentData);

        // Render Dynamic Form Grouped by Page
        this.renderDynamicForm(this.currentData);

        // Render Plain Text View
        this.renderPlainTextView(this.rawText);

        // Render Layout View
        this.updateLayoutView();

        // Render JSON View
        this.updateJsonView();

        // Render Original Document Preview
        this.renderPreview(payload);
    }

    /* =========================================================================
     * DYNAMIC FORM RENDERING (Grouped Page-by-Page)
     * ========================================================================= */

    renderDynamicForm(data) {
        if (!this.dynamicFormContainer) return;
        this.dynamicFormContainer.innerHTML = '';

        if (!data || ((!data.sections || data.sections.length === 0) && (!data.tables || data.tables.length === 0))) {
            this.dynamicFormContainer.innerHTML = `
                <div class="alert alert-warning py-3 text-center">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> No fields detected in this document.
                </div>`;
            return;
        }

        // Show warnings banner if any warnings exist
        if (data.warnings && data.warnings.length > 0) {
            const warnAlert = document.createElement('div');
            warnAlert.className = 'alert alert-warning py-2 px-3 small mb-3 d-flex align-items-center gap-2';
            warnAlert.innerHTML = `<i class="bi bi-info-circle-fill text-warning"></i> <span>${data.warnings.join(' • ')}</span>`;
            this.dynamicFormContainer.appendChild(warnAlert);
        }

        const totalPages = this.pdfTotalPages || data.total_pages || data.pages || 1;

        // Collect pages to render
        let pagesToRender = [];
        if (Array.isArray(data.requested_pages) && data.requested_pages.length > 0) {
            pagesToRender = [...data.requested_pages];
        } else if (typeof data.page_number === 'number' || /^\d+$/.test(String(data.page_number))) {
            pagesToRender = [parseInt(data.page_number, 10)];
        } else {
            const pageSet = new Set();
            (data.sections || []).forEach(s => {
                if (s.page) pageSet.add(parseInt(s.page, 10));
                (s.fields || []).forEach(f => { if (f.page) pageSet.add(parseInt(f.page, 10)); });
            });
            (data.tables || []).forEach(t => { if (t.page) pageSet.add(parseInt(t.page, 10)); });
            pagesToRender = Array.from(pageSet).sort((a, b) => a - b);
            if (pagesToRender.length === 0) pagesToRender = [1];
        }

        pagesToRender.forEach(pageNum => {
            // Find all sections belonging to this page
            const pageSections = (data.sections || []).filter(s => {
                if (s.page) return parseInt(s.page, 10) === pageNum;
                return s.fields && s.fields.some(f => parseInt(f.page, 10) === pageNum);
            });

            // Find all tables belonging to this page
            const pageTables = (data.tables || []).filter(t => parseInt(t.page || 1, 10) === pageNum);

            let pageFieldsCount = 0;
            pageSections.forEach(s => {
                pageFieldsCount += (s.fields || []).filter(f => !f.page || parseInt(f.page, 10) === pageNum).length;
            });

            // Page Result Block container
            const pageBlock = document.createElement('div');
            pageBlock.className = 'page-result-block mb-4';
            pageBlock.id = `page_result_block_${pageNum}`;

            // Header Banner: "Page X of Y"
            const pageHeader = document.createElement('div');
            pageHeader.className = 'page-result-header';
            pageHeader.innerHTML = `
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-text-fill text-primary fs-5"></i>
                    <h4 class="mb-0 fw-bold">Page ${pageNum} of ${totalPages}</h4>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-white text-secondary border small">${pageFieldsCount} fields</span>
                    ${pageTables.length > 0 ? `<span class="badge bg-white text-secondary border small">${pageTables.length} tables</span>` : ''}
                </div>
            `;
            pageBlock.appendChild(pageHeader);

            // Body: Contains sections and tables belonging to this page
            const pageBody = document.createElement('div');
            pageBody.className = 'page-result-body';

            if (pageSections.length === 0 && pageTables.length === 0) {
                pageBody.innerHTML = `
                    <div class="alert alert-light border py-2 px-3 small text-muted mb-0">
                        <i class="bi bi-info-circle me-1"></i> No structured fields or tables detected on Page ${pageNum}.
                    </div>`;
            } else {
                // Render sections for this page
                pageSections.forEach(sec => {
                    const pageFields = (sec.fields || []).filter(f => !f.page || parseInt(f.page, 10) === pageNum);
                    if (pageFields.length === 0) return;

                    const secCard = document.createElement('div');
                    secCard.className = 'dynamic-section-card';
                    secCard.id = `card_${sec.id}`;

                    const sHeader = document.createElement('div');
                    sHeader.className = 'dynamic-section-header';
                    sHeader.innerHTML = `
                        <h5 class="dynamic-section-title mb-0">
                            <i class="bi bi-folder-fill text-primary"></i> ${this.escapeHtml(sec.title)}
                        </h5>
                        <span class="badge bg-secondary-subtle text-secondary border small">${pageFields.length} fields</span>
                    `;

                    const sBody = document.createElement('div');
                    sBody.className = 'dynamic-section-body';

                    const row = document.createElement('div');
                    row.className = 'row g-3';

                    pageFields.forEach(fld => {
                        const col = document.createElement('div');
                        col.className = (fld.type === 'textarea' || (fld.value && fld.value.length > 60)) ? 'col-12' : 'col-md-6';
                        col.appendChild(this.createFieldElement(sec.id, fld));
                        row.appendChild(col);
                    });

                    sBody.appendChild(row);
                    secCard.appendChild(sHeader);
                    secCard.appendChild(sBody);
                    pageBody.appendChild(secCard);
                });

                // Render tables for this page
                pageTables.forEach(tbl => {
                    const tblCard = this.createTableElement(tbl);
                    pageBody.appendChild(tblCard);
                });
            }

            pageBlock.appendChild(pageBody);
            this.dynamicFormContainer.appendChild(pageBlock);
        });
    }

    createFieldElement(secId, fld) {
        const group = document.createElement('div');
        group.className = 'dynamic-field-group';

        // Label row with metadata badges
        const labelRow = document.createElement('div');
        labelRow.className = 'dynamic-field-label-row';

        const labelText = document.createElement('label');
        labelText.setAttribute('for', fld.id);
        labelText.textContent = fld.label;

        const badgesContainer = document.createElement('div');
        badgesContainer.className = 'field-badges';

        // Page badge
        if (fld.page) {
            const pBadge = document.createElement('span');
            pBadge.className = 'badge-page';
            pBadge.textContent = `P.${fld.page}`;
            badgesContainer.appendChild(pBadge);
        }

        labelRow.appendChild(labelText);
        if (badgesContainer.children.length > 0) {
            labelRow.appendChild(badgesContainer);
        }
        group.appendChild(labelRow);

        // Create Input depending on Type
        let inputEl;

        if (fld.type === 'textarea') {
            inputEl = document.createElement('textarea');
            inputEl.rows = 2;
            inputEl.className = 'form-control';
            inputEl.value = fld.value || '';
        } else if (fld.type === 'checkbox') {
            const checkWrapper = document.createElement('div');
            checkWrapper.className = 'form-check form-switch mt-1';
            inputEl = document.createElement('input');
            inputEl.type = 'checkbox';
            inputEl.className = 'form-check-input';
            inputEl.checked = ['true', 'yes', '1', 'હા', 'checked'].includes(String(fld.value).toLowerCase());
            
            const checkLabel = document.createElement('label');
            checkLabel.className = 'form-check-label small text-muted';
            checkLabel.textContent = inputEl.checked ? 'Checked / Active' : 'Unchecked';
            inputEl.addEventListener('change', () => {
                checkLabel.textContent = inputEl.checked ? 'Checked / Active' : 'Unchecked';
            });
            checkWrapper.appendChild(inputEl);
            checkWrapper.appendChild(checkLabel);
        } else if (fld.type === 'currency') {
            const inputGroup = document.createElement('div');
            inputGroup.className = 'input-group';
            inputGroup.innerHTML = '<span class="input-group-text bg-light text-muted">₹</span>';
            inputEl = document.createElement('input');
            inputEl.type = 'text';
            inputEl.className = 'form-control';
            inputEl.value = fld.value || '';
            inputGroup.appendChild(inputEl);
            group.appendChild(inputGroup);
        } else {
            inputEl = document.createElement('input');
            inputEl.type = fld.type === 'date' ? 'date' : (fld.type === 'number' ? 'number' : 'text');
            if (fld.type === 'number') inputEl.step = 'any';
            inputEl.className = 'form-control';
            inputEl.value = fld.value || '';
        }

        if (inputEl) {
            inputEl.id = fld.id;
            inputEl.setAttribute('data-sec-id', secId);
            inputEl.setAttribute('data-fld-id', fld.id);

            // Track active input for Gujarati keypad
            inputEl.addEventListener('focus', () => {
                this.activeInput = inputEl;
                // Scroll preview to page if available
                if (fld.page && this.pdfPageMode === 'all') {
                    this.scrollToPdfPage(fld.page);
                }
            });

            // Track user edits
            inputEl.addEventListener('input', () => {
                const newVal = (fld.type === 'checkbox') ? (inputEl.checked ? 'true' : 'false') : inputEl.value;
                this.onFieldValueChange(secId, fld.id, newVal);
            });

            if (fld.type !== 'currency' && fld.type !== 'checkbox') {
                group.appendChild(inputEl);
            } else if (fld.type === 'checkbox') {
                group.appendChild(inputEl.parentElement);
            }
        }

        // Source text hint (Original OCR recognized text)
        if (fld.source_text && fld.source_text !== fld.value) {
            const hint = document.createElement('div');
            hint.className = 'field-source-hint';
            hint.title = `Original OCR Text: "${fld.source_text}"`;
            hint.innerHTML = `<i class="bi bi-receipt me-1"></i> OCR: ${this.escapeHtml(fld.source_text)}`;
            group.appendChild(hint);
        }

        return group;
    }

    createTableElement(tbl) {
        const tblCard = document.createElement('div');
        tblCard.className = 'dynamic-table-container';
        tblCard.id = `card_${tbl.id}`;

        const header = document.createElement('div');
        header.className = 'dynamic-table-header';
        header.innerHTML = `
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-table text-primary"></i>
                <h4 class="dynamic-table-title">${this.escapeHtml(tbl.title)}</h4>
                <span class="badge bg-light text-dark border small">${tbl.rows.length} rows</span>
            </div>
            <button type="button" class="btn btn-xs btn-outline-primary shadow-xs" data-tbl-add="${tbl.id}">
                <i class="bi bi-plus-circle me-1"></i> Add Row
            </button>
        `;

        const responsiveDiv = document.createElement('div');
        responsiveDiv.className = 'dynamic-table-responsive';

        const table = document.createElement('table');
        table.className = 'table table-sm table-hover dynamic-table';

        // Table Header
        const thead = document.createElement('thead');
        const headerRow = document.createElement('tr');
        headerRow.innerHTML = '<th style="width: 38px;" class="text-center">#</th>';

        tbl.columns.forEach(col => {
            const th = document.createElement('th');
            th.textContent = col;
            headerRow.appendChild(th);
        });

        headerRow.innerHTML += '<th style="width: 44px;" class="text-center">Action</th>';
        thead.appendChild(headerRow);
        table.appendChild(thead);

        // Table Body
        const tbody = document.createElement('tbody');
        tbody.id = `tbody_${tbl.id}`;

        tbl.rows.forEach((row, rIdx) => {
            tbody.appendChild(this.createTableRowElement(tbl, row, rIdx));
        });

        table.appendChild(tbody);
        responsiveDiv.appendChild(table);
        tblCard.appendChild(header);
        tblCard.appendChild(responsiveDiv);

        // Bind Add Row button
        header.querySelector(`[data-tbl-add="${tbl.id}"]`).addEventListener('click', () => {
            this.addTableRow(tbl.id);
        });

        return tblCard;
    }

    createTableRowElement(tbl, rowData, rIdx) {
        const tr = document.createElement('tr');
        tr.setAttribute('data-row-idx', rIdx);

        // Row index cell
        const indexTd = document.createElement('td');
        indexTd.className = 'text-center text-muted small fw-semibold';
        indexTd.textContent = rIdx + 1;
        tr.appendChild(indexTd);

        // Data cells
        tbl.columns.forEach(col => {
            const td = document.createElement('td');
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control form-control-sm';
            input.value = rowData[col] !== undefined ? rowData[col] : '';

            input.addEventListener('focus', () => { this.activeInput = input; });
            input.addEventListener('input', () => {
                this.onTableCellChange(tbl.id, rIdx, col, input.value);
            });

            td.appendChild(input);
            tr.appendChild(td);
        });

        // Delete Row action cell
        const actTd = document.createElement('td');
        actTd.className = 'text-center';
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn-remove-row';
        delBtn.title = 'Delete this row';
        delBtn.innerHTML = '<i class="bi bi-trash3-fill"></i>';
        delBtn.addEventListener('click', () => {
            this.removeTableRow(tbl.id, rIdx);
        });

        actTd.appendChild(delBtn);
        tr.appendChild(actTd);

        return tr;
    }

    addTableRow(tblId) {
        const tbl = this.currentData.tables.find(t => t.id === tblId);
        if (!tbl) return;

        const newRow = {};
        tbl.columns.forEach(col => { newRow[col] = ''; });
        tbl.rows.push(newRow);

        const tbody = document.getElementById(`tbody_${tblId}`);
        if (tbody) {
            const rIdx = tbl.rows.length - 1;
            tbody.appendChild(this.createTableRowElement(tbl, newRow, rIdx));
        }

        this.updateJsonView();
        this.updateCompareView();
    }

    removeTableRow(tblId, rIdx) {
        const tbl = this.currentData.tables.find(t => t.id === tblId);
        if (!tbl) return;

        tbl.rows.splice(rIdx, 1);
        const tbody = document.getElementById(`tbody_${tblId}`);
        if (tbody) {
            tbody.innerHTML = '';
            tbl.rows.forEach((row, idx) => {
                tbody.appendChild(this.createTableRowElement(tbl, row, idx));
            });
        }

        this.updateJsonView();
        this.updateCompareView();
    }

    onFieldValueChange(secId, fldId, newVal) {
        const sec = this.currentData.sections.find(s => s.id === secId);
        if (!sec) return;
        const fld = sec.fields.find(f => f.id === fldId);
        if (!fld) return;

        fld.value = newVal;
        this.updateJsonView();
        this.updateCompareView();
    }

    onTableCellChange(tblId, rIdx, colName, newVal) {
        const tbl = this.currentData.tables.find(t => t.id === tblId);
        if (!tbl || !tbl.rows[rIdx]) return;

        tbl.rows[rIdx][colName] = newVal;
        this.updateJsonView();
        this.updateCompareView();
    }

    /* =========================================================================
     * TAB VIEWS: LAYOUT, PLAIN TEXT, JSON, AND COMPARE (Section 12)
     * ========================================================================= */

    updateDocMetadataBar(data) {
        if (!this.docMetaBar) return;
        this.docMetaBar.classList.remove('d-none');

        if (this.docTypePill) {
            this.docTypePill.innerHTML = `<i class="bi bi-file-earmark-text-fill"></i> ${this.escapeHtml(data.document_type || 'Unknown')}`;
        }
        if (this.docLangPill) {
            const langs = Array.isArray(data.language) ? data.language.join(', ') : data.language;
            this.docLangPill.innerHTML = `<i class="bi bi-translate me-1"></i> ${this.escapeHtml(langs || 'English')}`;
        }
        if (this.docPagePill) {
            const total = this.pdfTotalPages || this.currentRecord?.total_pages || data.total_pages || data.pages || 1;
            const pNum = this.currentRecord?.page_number ?? data.page_number;
            if (pNum && pNum !== 'all') {
                if (typeof pNum === 'number' || /^\d+$/.test(String(pNum))) {
                    this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> Page ${pNum} of ${total}`;
                } else if (String(pNum).includes('-')) {
                    this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> Range ${pNum} of ${total}`;
                } else {
                    this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> Pages: ${pNum} (of ${total})`;
                }
            } else {
                this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> All ${total} ${total > 1 ? 'Pages' : 'Page'}`;
            }
        }
    }

    renderPlainTextView(text) {
        if (!this.plainTextContent) return;
        this.plainTextContent.textContent = text || 'No text extracted.';

        // Setup page tabs if multi-page
        if (this.plainTextPageNav && text) {
            this.plainTextPageNav.innerHTML = '';
            const pageMatches = [...text.matchAll(/---\s*Page\s*(\d+)\s*---/gi)];

            if (pageMatches.length > 1) {
                const allBtn = document.createElement('li');
                allBtn.className = 'nav-item';
                allBtn.innerHTML = `<button class="nav-link active py-1 px-2 small" type="button">All Selected Pages</button>`;
                allBtn.querySelector('button').addEventListener('click', (e) => {
                    this.plainTextPageNav.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
                    e.target.classList.add('active');
                    this.plainTextContent.textContent = text;
                });
                this.plainTextPageNav.appendChild(allBtn);

                pageMatches.forEach((m, idx) => {
                    const pNum = m[1];
                    const startIdx = m.index;
                    const nextMatch = pageMatches[idx + 1];
                    const endIdx = nextMatch ? nextMatch.index : text.length;
                    const pText = text.substring(startIdx, endIdx).trim();

                    const li = document.createElement('li');
                    li.className = 'nav-item';
                    li.innerHTML = `<button class="nav-link py-1 px-2 small" type="button">Page ${pNum}</button>`;
                    li.querySelector('button').addEventListener('click', (e) => {
                        this.plainTextPageNav.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
                        e.target.classList.add('active');
                        this.plainTextContent.textContent = pText;
                    });
                    this.plainTextPageNav.appendChild(li);
                });
            }
        }
    }

    filterPlainText(query) {
        if (!this.plainTextContent) return;
        const full = this.rawText;
        if (!query || query.trim() === '') {
            this.plainTextContent.textContent = full;
            return;
        }

        // Highlight matching lines
        const qLower = query.toLowerCase();
        const lines = full.split('\n');
        const matched = lines.filter(l => l.toLowerCase().includes(qLower));
        this.plainTextContent.textContent = matched.length > 0 ? matched.join('\n') : `No matching lines found for "${query}"`;
    }

    updateLayoutView() {
        if (!this.layoutBlocksContainer || !this.currentData) return;
        this.layoutBlocksContainer.innerHTML = '';

        const totalPages = this.pdfTotalPages || this.currentData.total_pages || 1;
        let pagesToRender = [];
        if (Array.isArray(this.currentData.requested_pages) && this.currentData.requested_pages.length > 0) {
            pagesToRender = [...this.currentData.requested_pages];
        } else if (typeof this.currentData.page_number === 'number' || /^\d+$/.test(String(this.currentData.page_number))) {
            pagesToRender = [parseInt(this.currentData.page_number, 10)];
        } else {
            const pageSet = new Set();
            (this.currentData.sections || []).forEach(s => {
                if (s.page) pageSet.add(parseInt(s.page, 10));
                (s.fields || []).forEach(f => { if (f.page) pageSet.add(parseInt(f.page, 10)); });
            });
            pagesToRender = Array.from(pageSet).sort((a, b) => a - b);
            if (pagesToRender.length === 0) pagesToRender = [1];
        }

        pagesToRender.forEach(pageNum => {
            const pageSections = (this.currentData.sections || []).filter(s => {
                if (s.page) return parseInt(s.page, 10) === pageNum;
                return s.fields && s.fields.some(f => parseInt(f.page, 10) === pageNum);
            });

            if (pageSections.length === 0) return;

            const pageBlock = document.createElement('div');
            pageBlock.className = 'mb-3';

            const pBadge = document.createElement('div');
            pBadge.className = 'fw-bold text-dark mb-2 small d-flex align-items-center gap-1';
            pBadge.innerHTML = `<i class="bi bi-file-earmark-text text-primary"></i> Page ${pageNum} of ${totalPages}`;
            pageBlock.appendChild(pBadge);

            pageSections.forEach(sec => {
                const pageFields = (sec.fields || []).filter(f => !f.page || parseInt(f.page, 10) === pageNum);
                if (pageFields.length === 0) return;

                const card = document.createElement('div');
                card.className = 'layout-block-card';

                const header = document.createElement('div');
                header.className = 'layout-block-header';
                header.innerHTML = `
                    <span class="fw-bold text-dark"><i class="bi bi-bounding-box me-1"></i> ${this.escapeHtml(sec.title)}</span>
                    <span class="badge bg-light text-muted border">${pageFields.length} tokens</span>
                `;

                const chipsDiv = document.createElement('div');
                chipsDiv.className = 'layout-block-fields';

                pageFields.forEach(fld => {
                    const chip = document.createElement('div');
                    chip.className = 'layout-field-chip';
                    chip.title = `Field ID: ${fld.id} • Value: ${fld.value}`;
                    chip.innerHTML = `
                        <span class="fw-semibold text-secondary">${this.escapeHtml(fld.label)}:</span>
                        <span class="text-dark">${this.escapeHtml(String(fld.value).substring(0, 30))}</span>
                        <span class="badge bg-secondary-subtle text-secondary small">P.${fld.page || pageNum}</span>
                    `;
                    chip.style.cursor = 'pointer';
                    chip.addEventListener('click', () => {
                        const tabBtn = document.querySelector('#extractorTabNav button[data-bs-target="#tabExtractedData"]');
                        if (tabBtn) {
                            const tab = new bootstrap.Tab(tabBtn);
                            tab.show();
                        }
                        const input = document.getElementById(fld.id);
                        if (input) {
                            input.focus();
                            input.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    });
                    chipsDiv.appendChild(chip);
                });

                card.appendChild(header);
                card.appendChild(chipsDiv);
                pageBlock.appendChild(card);
            });

            this.layoutBlocksContainer.appendChild(pageBlock);
        });
    }

    updateJsonView() {
        if (!this.jsonDataPre || !this.currentData) return;
        this.jsonDataPre.textContent = JSON.stringify(this.currentData, null, 2);
    }

    resetFormToOriginal() {
        if (!this.originalData) return;
        this.currentData = JSON.parse(JSON.stringify(this.originalData));
        this.renderDynamicForm(this.currentData);
        this.updateJsonView();
        this.showToast('Reset all form fields to original recognized OCR values.');
    }

    /* =========================================================================
     * ORIGINAL DOCUMENT PREVIEW (Section 10)
     * ========================================================================= */

    renderPreview(payload) {
        if (this.emptyPreviewPlaceholder) this.emptyPreviewPlaceholder.classList.add('d-none');

        if (payload.is_pdf) {
            if (this.uploadedImageContainer) this.uploadedImageContainer.classList.add('d-none');
            if (this.uploadedPdfContainer) this.uploadedPdfContainer.classList.remove('d-none');
            if (this.pdfControlsBar) this.pdfControlsBar.classList.remove('d-none');
            if (this.previewCardFooter) this.previewCardFooter.classList.remove('d-none');

            this.updateFooterPageSelector();

            if (!this.pdfDoc || this.currentPdfUrl !== payload.view_url) {
                this.loadPdfDocument(payload.view_url);
            } else {
                this.renderPdfByCurrentMode();
            }
        } else {
            if (this.uploadedPdfContainer) this.uploadedPdfContainer.classList.add('d-none');
            if (this.pdfControlsBar) this.pdfControlsBar.classList.add('d-none');
            if (this.previewCardFooter) this.previewCardFooter.classList.add('d-none');
            if (this.uploadedImageContainer) {
                this.uploadedImageContainer.classList.remove('d-none');
                if (this.uploadedImageEl) {
                    this.uploadedImageEl.src = payload.view_url;
                }
            }
        }
    }

    loadPdfDocument(url) {
        if (!window.pdfjsLib) {
            console.error('PDF.js library is not loaded');
            return;
        }

        this.currentPdfUrl = url;
        const loadingTask = window.pdfjsLib.getDocument({
            url: url,
            cMapUrl: 'assets/lib/pdfjs/cmaps/',
            cMapPacked: true,
        });

        loadingTask.promise.then(pdf => {
            this.pdfDoc = pdf;
            this.pdfTotalPages = pdf.numPages;
            this.updateFooterPageSelector();
            this.renderPdfByCurrentMode();
        }).catch(err => {
            console.error('Error loading PDF document:', err);
            this.showError('Could not render PDF preview: ' + err.message);
        });
    }

    selectAndExtractPage(pageNum) {
        if (!this.currentRecord || !this.currentRecord.record_id) return;

        if (pageNum === 'all') {
            this.pdfPageMode = 'all';
            this.extractedPage = 'all';
            if (this.pdfPageModeGroup) {
                this.pdfPageModeGroup.querySelectorAll('button').forEach(b => {
                    b.classList.toggle('active', b.getAttribute('data-mode') === 'all');
                });
            }
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `All Pages (${this.pdfTotalPages || 1})`;
            }
            this.updateFooterPageSelector();
            this.renderPdfByCurrentMode();
            this.reextractDocument(this.currentRecord.record_id, 'all');
        } else {
            let p = parseInt(pageNum, 10);
            if (isNaN(p) || p < 1) p = 1;
            if (this.pdfTotalPages && p > this.pdfTotalPages) p = this.pdfTotalPages;
            this.pdfCurrentPage = p;
            this.extractedPage = p;
            this.pdfPageMode = 'single';

            if (this.pdfPageModeGroup) {
                this.pdfPageModeGroup.querySelectorAll('button').forEach(b => {
                    b.classList.toggle('active', b.getAttribute('data-mode') === 'single');
                });
            }
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `Page ${p} of ${this.pdfTotalPages || 1}`;
            }
            this.updateFooterPageSelector();
            this.renderPdfSinglePage(p);
            this.reextractDocument(this.currentRecord.record_id, p);
        }
    }

    updateFooterPageSelector() {
        if (!this.footerPdfPageSelect) return;
        const total = this.pdfTotalPages || this.currentRecord?.total_pages || 1;
        const current = this.pdfCurrentPage || 1;
        const mode = this.pdfPageMode || 'single';

        this.footerPdfPageSelect.innerHTML = '';

        if (total > 1) {
            const optAll = document.createElement('option');
            optAll.value = 'all';
            optAll.textContent = `All Pages (${total})`;
            if (mode === 'all') optAll.selected = true;
            this.footerPdfPageSelect.appendChild(optAll);
        }

        for (let i = 1; i <= total; i++) {
            const opt = document.createElement('option');
            opt.value = String(i);
            opt.textContent = `Page ${i} of ${total}`;
            if (mode !== 'all' && i === current) opt.selected = true;
            this.footerPdfPageSelect.appendChild(opt);
        }

        if (this.footerPdfPageBadge) {
            if (mode === 'all') {
                this.footerPdfPageBadge.textContent = `All Pages (${total})`;
            } else if (mode === 'range') {
                this.footerPdfPageBadge.textContent = `Range ${this.extractedPage}`;
            } else if (mode === 'custom') {
                this.footerPdfPageBadge.textContent = `Pages: ${this.extractedPage}`;
            } else {
                this.footerPdfPageBadge.textContent = `Page ${current} of ${total}`;
            }
        }

        if (this.footerPdfPrevBtn) {
            this.footerPdfPrevBtn.disabled = (mode === 'all' || current <= 1);
        }
        if (this.footerPdfNextBtn) {
            this.footerPdfNextBtn.disabled = (mode === 'all' || current >= total);
        }
    }

    setPdfPageMode(mode) {
        this.pdfPageMode = mode;
        if (this.pdfRangeNavContainer) this.pdfRangeNavContainer.classList.toggle('d-none', mode !== 'range');
        if (this.pdfCustomNavContainer) this.pdfCustomNavContainer.classList.toggle('d-none', mode !== 'custom');

        if (mode === 'all') {
            this.selectAndExtractPage('all');
        } else if (mode === 'single') {
            this.selectAndExtractPage(this.pdfCurrentPage || 1);
        } else if (mode === 'range') {
            if (this.pdfSelectionBadge) {
                const val = this.pdfRangeInput?.value.trim();
                this.pdfSelectionBadge.textContent = val ? `Range ${val}` : 'Page Range';
            }
            this.updateFooterPageSelector();
            if (this.pdfRangeInput && this.pdfRangeInput.value.trim()) {
                this.applyPdfRange();
            } else {
                this.renderPdfByCurrentMode();
            }
        } else if (mode === 'custom') {
            if (this.pdfSelectionBadge) {
                const val = this.pdfCustomInput?.value.trim();
                this.pdfSelectionBadge.textContent = val ? `Pages: ${val}` : 'Custom Pages';
            }
            this.updateFooterPageSelector();
            if (this.pdfCustomInput && this.pdfCustomInput.value.trim()) {
                this.applyPdfCustom();
            } else {
                this.renderPdfByCurrentMode();
            }
        }
    }

    renderPdfByCurrentMode() {
        if (!this.pdfDoc) return;

        if (this.pdfPageMode === 'all') {
            const allPages = [];
            for (let i = 1; i <= this.pdfTotalPages; i++) allPages.push(i);
            this.renderPdfPagesList(allPages);
        } else if (this.pdfPageMode === 'single') {
            this.renderPdfPagesList([this.pdfCurrentPage]);
        } else if (this.pdfPageMode === 'range') {
            const val = this.pdfRangeInput?.value.trim() || '';
            const match = val.match(/^(\d+)\s*-\s*(\d+)$/);
            if (match) {
                let start = Math.max(1, parseInt(match[1], 10));
                let end = Math.min(this.pdfTotalPages, parseInt(match[2], 10));
                if (start > end) [start, end] = [end, start];
                const pages = [];
                for (let i = start; i <= end; i++) pages.push(i);
                this.renderPdfPagesList(pages);
            } else {
                this.renderPdfPagesList([this.pdfCurrentPage || 1]);
            }
        } else if (this.pdfPageMode === 'custom') {
            const val = this.pdfCustomInput?.value.trim() || '';
            const parts = val.split(/[,;\s]+/);
            const pages = [];
            parts.forEach(p => {
                const num = parseInt(p, 10);
                if (!isNaN(num) && num >= 1 && num <= this.pdfTotalPages && !pages.includes(num)) {
                    pages.push(num);
                }
            });
            if (pages.length > 0) {
                pages.sort((a, b) => a - b);
                this.renderPdfPagesList(pages);
            } else {
                this.renderPdfPagesList([this.pdfCurrentPage || 1]);
            }
        }
    }

    renderPdfSinglePage(pageNum) {
        if (this.pdfPageNumInput) this.pdfPageNumInput.value = pageNum;
        this.renderPdfPagesList([pageNum]);
    }

    applyPdfRange() {
        const val = this.pdfRangeInput?.value.trim() || '';
        const match = val.match(/^(\d+)\s*-\s*(\d+)$/);
        if (!match) {
            this.showError('Invalid page range format. Please use "start-end" (e.g. 1-2).');
            return;
        }
        let start = parseInt(match[1], 10);
        let end = parseInt(match[2], 10);
        if (start < 1) start = 1;
        if (end > this.pdfTotalPages) end = this.pdfTotalPages;
        if (start > end) [start, end] = [end, start];

        const rangeStr = `${start}-${end}`;
        this.pdfPageMode = 'range';
        this.extractedPage = rangeStr;

        if (this.pdfSelectionBadge) this.pdfSelectionBadge.textContent = `Range ${rangeStr}`;
        if (this.pdfPageModeGroup) {
            this.pdfPageModeGroup.querySelectorAll('button').forEach(b => {
                b.classList.toggle('active', b.getAttribute('data-mode') === 'range');
            });
        }

        const pages = [];
        for (let i = start; i <= end; i++) pages.push(i);
        this.renderPdfPagesList(pages);

        if (this.currentRecord && this.currentRecord.record_id) {
            this.reextractDocument(this.currentRecord.record_id, rangeStr);
        }
    }

    applyPdfCustom() {
        const val = this.pdfCustomInput?.value.trim() || '';
        const parts = val.split(/[,;\s]+/);
        const pages = [];
        parts.forEach(p => {
            const num = parseInt(p, 10);
            if (!isNaN(num) && num >= 1 && num <= this.pdfTotalPages && !pages.includes(num)) {
                pages.push(num);
            }
        });

        if (pages.length === 0) {
            this.showError('Please enter valid comma-separated page numbers.');
            return;
        }

        pages.sort((a, b) => a - b);
        const customStr = pages.join(',');
        this.pdfPageMode = 'custom';
        this.extractedPage = customStr;

        if (this.pdfSelectionBadge) this.pdfSelectionBadge.textContent = `Pages: ${pages.join(', ')}`;
        if (this.pdfPageModeGroup) {
            this.pdfPageModeGroup.querySelectorAll('button').forEach(b => {
                b.classList.toggle('active', b.getAttribute('data-mode') === 'custom');
            });
        }

        this.renderPdfPagesList(pages);

        if (this.currentRecord && this.currentRecord.record_id) {
            this.reextractDocument(this.currentRecord.record_id, customStr);
        }
    }

    renderPdfPagesList(pageNumbers) {
        if (!this.pdfPagesRenderList || !this.pdfDoc) return;
        this.pdfPagesRenderList.innerHTML = '';

        pageNumbers.forEach(pageNum => {
            const pageContainer = document.createElement('div');
            pageContainer.className = 'pdf-page-container';
            pageContainer.id = `pdf_page_wrapper_${pageNum}`;
            pageContainer.style.cursor = 'pointer';
            pageContainer.title = `Click to extract Page ${pageNum} of ${this.pdfTotalPages}`;

            const badge = document.createElement('div');
            badge.className = 'pdf-page-badge';
            badge.textContent = `Page ${pageNum} of ${this.pdfTotalPages}`;

            const canvas = document.createElement('canvas');
            canvas.className = 'pdf-canvas';
            canvas.id = `pdf_canvas_${pageNum}`;

            pageContainer.appendChild(badge);
            pageContainer.appendChild(canvas);

            pageContainer.addEventListener('click', () => {
                this.selectAndExtractPage(pageNum);
            });

            this.pdfPagesRenderList.appendChild(pageContainer);

            this.pdfDoc.getPage(pageNum).then(page => {
                const viewport = page.getViewport({ scale: 1.5 * this.currentScale });
                const context = canvas.getContext('2d');
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                const renderContext = {
                    canvasContext: context,
                    viewport: viewport
                };
                page.render(renderContext);
            });
        });
    }

    scrollToPdfPage(pageNum) {
        const el = document.getElementById(`pdf_page_wrapper_${pageNum}`);
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            el.classList.add('preview-highlight');
            setTimeout(() => el.classList.remove('preview-highlight'), 1000);
        }
    }

    setZoom(scale) {
        if (scale === 'fit') {
            this.currentScale = 1.0;
        } else {
            this.currentScale = parseFloat(scale) || 1.0;
        }

        [this.zoomFitBtn, this.zoom90Btn, this.zoom100Btn, this.zoom125Btn].forEach(b => {
            if (b) b.classList.remove('active');
        });

        if (scale === 'fit' && this.zoomFitBtn) this.zoomFitBtn.classList.add('active');
        if (scale === 0.9 && this.zoom90Btn) this.zoom90Btn.classList.add('active');
        if (scale === 1.0 && this.zoom100Btn) this.zoom100Btn.classList.add('active');
        if (scale === 1.25 && this.zoom125Btn) this.zoom125Btn.classList.add('active');

        if (this.pdfDoc) {
            this.renderPdfByCurrentMode();
        } else if (this.uploadedImageEl) {
            this.uploadedImageEl.style.transform = `scale(${this.currentScale})`;
        }
    }

    /* =========================================================================
     * SAVE & EXPORT ENDPOINTS (Section 11)
     * ========================================================================= */

    saveChanges() {
        if (!this.currentRecord || !this.currentRecord.record_id) {
            this.showError('No active document record to save.');
            return;
        }

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        this.saveChangesBtn.disabled = true;
        this.saveChangesBtn.innerHTML = '<i class="bi bi-arrow-repeat spin-icon me-1"></i> Saving...';

        fetch('api/save.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf || '',
            },
            body: JSON.stringify({
                record_id: this.currentRecord.record_id,
                data: this.currentData,
                csrf_token: csrf || ''
            })
        })
        .then(res => res.json())
        .then(res => {
            this.saveChangesBtn.disabled = false;
            this.saveChangesBtn.innerHTML = '<i class="bi bi-cloud-check-fill me-1"></i> Save Changes';
            if (res.success) {
                this.showToast('All changes saved to database successfully!');
            } else {
                this.showError(res.message || 'Failed to save changes.');
            }
        })
        .catch(err => {
            this.saveChangesBtn.disabled = false;
            this.saveChangesBtn.innerHTML = '<i class="bi bi-cloud-check-fill me-1"></i> Save Changes';
            this.showError('Network error saving changes: ' + err.message);
        });
    }

    exportData(format) {
        if (!this.currentData) {
            this.showError('No extracted data available to export.');
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = `api/export.php?format=${format}`;
        form.target = '_blank';

        if (this.currentRecord && this.currentRecord.record_id) {
            const recInput = document.createElement('input');
            recInput.type = 'hidden';
            recInput.name = 'record_id';
            recInput.value = this.currentRecord.record_id;
            form.appendChild(recInput);
        }

        const dataInput = document.createElement('input');
        dataInput.type = 'hidden';
        dataInput.name = 'data';
        dataInput.value = JSON.stringify(this.currentData);
        form.appendChild(dataInput);

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }

    /* =========================================================================
     * GUJARATI HELPER KEYPAD & UTILITIES
     * ========================================================================= */

    insertCharIntoActiveInput(char) {
        if (!this.activeInput) {
            // Find first visible input
            this.activeInput = document.querySelector('#dynamicFormContainer input[type="text"], #dynamicFormContainer textarea');
        }
        if (!this.activeInput) return;

        const start = this.activeInput.selectionStart || this.activeInput.value.length;
        const end = this.activeInput.selectionEnd || this.activeInput.value.length;
        const text = this.activeInput.value;

        this.activeInput.value = text.substring(0, start) + char + text.substring(end);
        this.activeInput.selectionStart = this.activeInput.selectionEnd = start + char.length;
        this.activeInput.focus();

        // Trigger input event
        this.activeInput.dispatchEvent(new Event('input', { bubbles: true }));
    }

    showProgress(show, label = 'Processing...') {
        if (!this.uploadProgressContainer) return;
        this.uploadProgressContainer.classList.toggle('d-none', !show);
        if (this.uploadProgressLabel) this.uploadProgressLabel.innerHTML = `<i class="bi bi-arrow-repeat spin-icon me-1"></i> ${label}`;
    }

    updateProgressBar(pct, label) {
        if (this.uploadProgressBar) this.uploadProgressBar.style.width = `${pct}%`;
        if (this.uploadProgressPercent) this.uploadProgressPercent.textContent = `${pct}%`;
        if (label && this.uploadProgressLabel) this.uploadProgressLabel.innerHTML = `<i class="bi bi-arrow-repeat spin-icon me-1"></i> ${label}`;
    }

    showError(msg) {
        if (!this.uploadErrorMessage) return;
        this.uploadErrorMessage.textContent = msg;
        this.uploadErrorMessage.classList.remove('d-none');
    }

    clearError() {
        if (!this.uploadErrorMessage) return;
        this.uploadErrorMessage.textContent = '';
        this.uploadErrorMessage.classList.add('d-none');
    }

    showToast(message) {
        const toast = document.createElement('div');
        toast.className = 'position-fixed bottom-0 end-0 p-3';
        toast.style.zIndex = '9999';
        toast.innerHTML = `
            <div class="toast align-items-center text-white bg-dark border-0 show shadow-lg" role="alert">
                <div class="d-flex">
                    <div class="toast-body small">
                        <i class="bi bi-check2-circle text-success me-2"></i> ${this.escapeHtml(message)}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>`;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 4000);
    }

    copyToClipboard(text, successMsg) {
        if (!text) return;
        navigator.clipboard.writeText(text).then(() => {
            this.showToast(successMsg || 'Copied to clipboard!');
        }).catch(() => {
            this.showError('Unable to copy text to clipboard.');
        });
    }

    resetWorkspace() {
        this.currentRecord = null;
        this.currentData = null;
        this.originalData = null;
        this.rawText = '';

        if (this.dropzone) this.dropzone.classList.remove('d-none');
        if (this.uploadedFileCard) this.uploadedFileCard.classList.add('d-none');
        if (this.docMetaBar) this.docMetaBar.classList.add('d-none');
        if (this.fileInput) this.fileInput.value = '';

        if (this.dynamicFormContainer) this.dynamicFormContainer.innerHTML = '';
        if (this.layoutBlocksContainer) this.layoutBlocksContainer.innerHTML = '';
        if (this.plainTextContent) this.plainTextContent.textContent = '';
        if (this.jsonDataPre) this.jsonDataPre.textContent = '';
        if (this.compareTableBody) this.compareTableBody.innerHTML = '';

        if (this.uploadedPdfContainer) this.uploadedPdfContainer.classList.add('d-none');
        if (this.uploadedImageContainer) this.uploadedImageContainer.classList.add('d-none');
        if (this.pdfControlsBar) this.pdfControlsBar.classList.add('d-none');
        if (this.emptyPreviewPlaceholder) this.emptyPreviewPlaceholder.classList.remove('d-none');
    }

    loadInitialDocument(initDoc) {
        if (initDoc) {
            this.onExtractionSuccess(initDoc);
        }
    }

    escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}

// Bootstrap App upon DOM Ready
document.addEventListener('DOMContentLoaded', () => {
    window.extractorApp = new UniversalExtractorApp();
});
