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
        this.compareTableBody = document.getElementById('compareTableBody');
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
        this.pdfSingleNavContainer = document.getElementById('pdfSingleNavContainer');
        this.pdfRangeNavContainer = document.getElementById('pdfRangeNavContainer');
        this.pdfCustomNavContainer = document.getElementById('pdfCustomNavContainer');
        this.pdfPrevPageBtn = document.getElementById('pdfPrevPageBtn');
        this.pdfNextPageBtn = document.getElementById('pdfNextPageBtn');
        this.pdfPageNumInput = document.getElementById('pdfPageNumInput');
        this.pdfTotalPagesDisplay = document.getElementById('pdfTotalPagesDisplay');
        this.pdfRangeInput = document.getElementById('pdfRangeInput');
        this.pdfApplyRangeBtn = document.getElementById('pdfApplyRangeBtn');
        this.pdfCustomInput = document.getElementById('pdfCustomInput');
        this.pdfApplyCustomBtn = document.getElementById('pdfApplyCustomBtn');
        this.pdfSelectionBadge = document.getElementById('pdfSelectionBadge');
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

        if (this.pdfPrevPageBtn) {
            this.pdfPrevPageBtn.addEventListener('click', () => {
                if (this.pdfCurrentPage > 1) {
                    this.selectAndExtractPage(this.pdfCurrentPage - 1);
                }
            });
        }

        if (this.pdfNextPageBtn) {
            this.pdfNextPageBtn.addEventListener('click', () => {
                if (this.pdfCurrentPage < this.pdfTotalPages) {
                    this.selectAndExtractPage(this.pdfCurrentPage + 1);
                }
            });
        }

        if (this.pdfPageNumInput) {
            this.pdfPageNumInput.addEventListener('change', () => {
                let p = parseInt(this.pdfPageNumInput.value, 10);
                if (isNaN(p) || p < 1) p = 1;
                if (p > this.pdfTotalPages) p = this.pdfTotalPages;
                this.selectAndExtractPage(p);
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
                } else if (targetId === '#tabCompare') {
                    this.updateCompareView();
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

        fetch('api/extract.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf || '',
            },
            body: JSON.stringify(bodyData)
        })
        .then(res => res.json())
        .then(res => {
            this.showProgress(false);
            if (res.success) {
                this.showToast(`Extracted ${pageLabel} successfully.`);
                this.onExtractionSuccess(res);
            } else {
                this.showError(res.message || 'Extraction failed.');
            }
        })
        .catch(err => {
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
        if (pNum && pNum !== 'all') {
            this.pdfCurrentPage = parseInt(pNum, 10);
            this.extractedPage = this.pdfCurrentPage;
            this.pdfPageMode = 'single';
        } else {
            this.extractedPage = 'all';
        }

        if (this.pdfTotalPagesDisplay) this.pdfTotalPagesDisplay.textContent = total;
        if (this.pdfPageNumInput) {
            this.pdfPageNumInput.max = total;
            this.pdfPageNumInput.value = this.pdfCurrentPage || 1;
        }

        if (this.pdfSelectionBadge) {
            this.pdfSelectionBadge.textContent = (pNum && pNum !== 'all') ? `Page ${pNum} of ${total}` : `All Pages (${total})`;
        }

        // Display uploaded file card & hide dropzone
        if (this.dropzone) this.dropzone.classList.add('d-none');
        if (this.uploadedFileCard) {
            this.uploadedFileCard.classList.remove('d-none');
            const nameEl = document.getElementById('uploadedFileName');
            const metaEl = document.getElementById('uploadedFileMeta');
            if (nameEl) nameEl.textContent = payload.original_name;
            if (metaEl) {
                const pageDesc = (pNum && pNum !== 'all') ? `Page ${pNum} of ${total}` : `${total} ${total > 1 ? 'pages' : 'page'}`;
                metaEl.textContent = `${payload.is_pdf ? 'PDF Document' : 'Image'} • ${pageDesc}`;
            }
        }

        // Update Document Metadata Bar
        this.updateDocMetadataBar(this.currentData);

        // Render Dynamic Form
        this.renderDynamicForm(this.currentData);

        // Render Plain Text View
        this.renderPlainTextView(this.rawText);

        // Render Layout View
        this.updateLayoutView();

        // Render JSON View
        this.updateJsonView();

        // Render Compare View
        this.updateCompareView();

        // Render Original Document Preview
        this.renderPreview(payload);
    }

    /* =========================================================================
     * DYNAMIC FORM RENDERING (Section 9)
     * ========================================================================= */

    renderDynamicForm(data) {
        if (!this.dynamicFormContainer) return;
        this.dynamicFormContainer.innerHTML = '';

        if (!data || !data.sections || data.sections.length === 0) {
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

        // Render Sections
        data.sections.forEach((sec, sIdx) => {
            const secCard = document.createElement('div');
            secCard.className = 'dynamic-section-card';
            secCard.id = `card_${sec.id}`;

            const header = document.createElement('div');
            header.className = 'dynamic-section-header';
            header.innerHTML = `
                <h3 class="dynamic-section-title">
                    <i class="bi bi-folder-fill text-primary"></i> ${this.escapeHtml(sec.title)}
                </h3>
                <span class="badge bg-secondary-subtle text-secondary border small">${sec.fields.length} fields</span>
            `;

            const body = document.createElement('div');
            body.className = 'dynamic-section-body';

            const row = document.createElement('div');
            row.className = 'row g-3';

            sec.fields.forEach(fld => {
                const col = document.createElement('div');
                col.className = (fld.type === 'textarea' || fld.value.length > 60) ? 'col-12' : 'col-md-6';

                col.appendChild(this.createFieldElement(sec.id, fld));
                row.appendChild(col);
            });

            body.appendChild(row);
            secCard.appendChild(header);
            secCard.appendChild(body);
            this.dynamicFormContainer.appendChild(secCard);
        });

        // Render Tables (if any detected)
        if (data.tables && data.tables.length > 0) {
            data.tables.forEach(tbl => {
                const tblCard = this.createTableElement(tbl);
                this.dynamicFormContainer.appendChild(tblCard);
            });
        }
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
            const total = this.currentRecord?.total_pages || this.pdfTotalPages || data.total_pages || data.pages || 1;
            const pNum = this.currentRecord?.page_number ?? data.page_number;
            if (pNum && pNum !== 'all') {
                this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> Page ${pNum} of ${total}`;
            } else {
                this.docPagePill.innerHTML = `<i class="bi bi-files me-1"></i> ${total} ${total > 1 ? 'Pages' : 'Page'}`;
            }
        }
    }

    renderPlainTextView(text) {
        if (!this.plainTextContent) return;
        this.plainTextContent.textContent = text || 'No text extracted.';

        // Setup page tabs if multi-page
        if (this.plainTextPageNav && text) {
            this.plainTextPageNav.innerHTML = '';
            const pages = text.split(/(?=---\s*Page\s*\d+\s*---)/i);

            const allBtn = document.createElement('li');
            allBtn.className = 'nav-item';
            allBtn.innerHTML = `<button class="nav-link active py-1 px-2 small" type="button">All Pages</button>`;
            allBtn.querySelector('button').addEventListener('click', (e) => {
                this.plainTextPageNav.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
                e.target.classList.add('active');
                this.plainTextContent.textContent = text;
            });
            this.plainTextPageNav.appendChild(allBtn);

            if (pages.length > 1) {
                pages.forEach((pText, pIdx) => {
                    const li = document.createElement('li');
                    li.className = 'nav-item';
                    li.innerHTML = `<button class="nav-link py-1 px-2 small" type="button">Page ${pIdx + 1}</button>`;
                    li.querySelector('button').addEventListener('click', (e) => {
                        this.plainTextPageNav.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
                        e.target.classList.add('active');
                        this.plainTextContent.textContent = pText.trim();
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

        this.currentData.sections.forEach(sec => {
            const card = document.createElement('div');
            card.className = 'layout-block-card';

            const header = document.createElement('div');
            header.className = 'layout-block-header';
            header.innerHTML = `
                <span class="fw-bold text-dark"><i class="bi bi-bounding-box me-1"></i> ${this.escapeHtml(sec.title)}</span>
                <span class="badge bg-light text-muted border">${sec.fields.length} tokens</span>
            `;

            const chipsDiv = document.createElement('div');
            chipsDiv.className = 'layout-block-fields';

            sec.fields.forEach(fld => {
                const chip = document.createElement('div');
                chip.className = 'layout-field-chip';
                chip.title = `Field ID: ${fld.id} • Value: ${fld.value} (Confidence: ${Math.round(fld.confidence * 100)}%)`;
                chip.innerHTML = `
                    <span class="fw-semibold text-secondary">${this.escapeHtml(fld.label)}:</span>
                    <span class="text-dark">${this.escapeHtml(String(fld.value).substring(0, 30))}</span>
                    <span class="badge bg-secondary-subtle text-secondary small">P.${fld.page}</span>
                `;
                chip.style.cursor = 'pointer';
                chip.addEventListener('click', () => {
                    // Switch to Extracted Data tab and focus input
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
            this.layoutBlocksContainer.appendChild(card);
        });
    }

    updateJsonView() {
        if (!this.jsonDataPre || !this.currentData) return;
        this.jsonDataPre.textContent = JSON.stringify(this.currentData, null, 2);
    }

    updateCompareView() {
        if (!this.compareTableBody || !this.currentData || !this.originalData) return;
        this.compareTableBody.innerHTML = '';

        let totalChanges = 0;

        this.currentData.sections.forEach(sec => {
            const origSec = this.originalData.sections.find(s => s.id === sec.id);

            sec.fields.forEach(fld => {
                const origFld = origSec?.fields.find(f => f.id === fld.id);
                const origVal = origFld ? String(origFld.value) : '';
                const currVal = String(fld.value);
                const hasChanged = origVal !== currVal;

                if (hasChanged) totalChanges++;

                const tr = document.createElement('tr');
                if (hasChanged) tr.className = 'table-warning';

                tr.innerHTML = `
                    <td class="small text-muted">${this.escapeHtml(sec.title)}</td>
                    <td class="fw-semibold small">${this.escapeHtml(fld.label)}</td>
                    <td class="small font-monospace">${this.escapeHtml(origVal || '—')}</td>
                    <td class="small font-monospace ${hasChanged ? 'fw-bold text-primary' : ''}">${this.escapeHtml(currVal || '—')}</td>
                    <td class="text-center small">
                        ${hasChanged ? '<span class="badge bg-warning text-dark"><i class="bi bi-pencil-fill me-1"></i> Edited</span>' : '<span class="badge bg-success-subtle text-success"><i class="bi bi-check2 me-1"></i> Match</span>'}
                    </td>
                `;
                this.compareTableBody.appendChild(tr);
            });
        });

        // Update compare badge
        const badge = document.getElementById('compareBadge');
        if (badge) {
            badge.textContent = totalChanges > 0 ? `${totalChanges} modified` : 'Identical';
            badge.className = totalChanges > 0 ? 'badge bg-warning text-dark ms-1' : 'badge bg-success-subtle text-success ms-1';
        }
    }

    resetFormToOriginal() {
        if (!this.originalData) return;
        this.currentData = JSON.parse(JSON.stringify(this.originalData));
        this.renderDynamicForm(this.currentData);
        this.updateJsonView();
        this.updateCompareView();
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

            if (!this.pdfDoc || this.currentPdfUrl !== payload.view_url) {
                this.loadPdfDocument(payload.view_url);
            } else {
                this.renderPdfByCurrentMode();
            }
        } else {
            if (this.uploadedPdfContainer) this.uploadedPdfContainer.classList.add('d-none');
            if (this.pdfControlsBar) this.pdfControlsBar.classList.add('d-none');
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
            if (this.pdfTotalPagesDisplay) this.pdfTotalPagesDisplay.textContent = this.pdfTotalPages;
            if (this.pdfPageNumInput) this.pdfPageNumInput.max = this.pdfTotalPages;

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
            if (this.pdfSingleNavContainer) this.pdfSingleNavContainer.classList.add('d-none');
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `All Pages (${this.pdfTotalPages || 1})`;
            }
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
            if (this.pdfSingleNavContainer) this.pdfSingleNavContainer.classList.remove('d-none');
            if (this.pdfPageNumInput) this.pdfPageNumInput.value = p;
            if (this.pdfTotalPagesDisplay) this.pdfTotalPagesDisplay.textContent = this.pdfTotalPages || 1;
            if (this.pdfSelectionBadge) {
                this.pdfSelectionBadge.textContent = `Page ${p} of ${this.pdfTotalPages || 1}`;
            }

            this.renderPdfSinglePage(p);
            this.reextractDocument(this.currentRecord.record_id, p);
        }
    }

    setPdfPageMode(mode) {
        this.pdfPageMode = mode;
        if (this.pdfSingleNavContainer) this.pdfSingleNavContainer.classList.toggle('d-none', mode !== 'single');
        if (this.pdfRangeNavContainer) this.pdfRangeNavContainer.classList.toggle('d-none', mode !== 'range');
        if (this.pdfCustomNavContainer) this.pdfCustomNavContainer.classList.toggle('d-none', mode !== 'custom');

        if (this.pdfSelectionBadge) {
            this.pdfSelectionBadge.textContent = mode === 'all' ? `All Pages (${this.pdfTotalPages || 1})` : `Mode: ${mode}`;
        }

        this.renderPdfByCurrentMode();
    }

    renderPdfByCurrentMode() {
        if (!this.pdfDoc) return;

        if (this.pdfPageMode === 'all') {
            const allPages = [];
            for (let i = 1; i <= this.pdfTotalPages; i++) allPages.push(i);
            this.renderPdfPagesList(allPages);
        } else if (this.pdfPageMode === 'single') {
            this.renderPdfPagesList([this.pdfCurrentPage]);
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

        const pages = [];
        for (let i = start; i <= end; i++) pages.push(i);
        this.renderPdfPagesList(pages);
        if (this.pdfSelectionBadge) this.pdfSelectionBadge.textContent = `Range ${start}-${end}`;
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
        this.renderPdfPagesList(pages);
        if (this.pdfSelectionBadge) this.pdfSelectionBadge.textContent = `Pages: ${pages.join(', ')}`;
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
                this.updateCompareView();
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
