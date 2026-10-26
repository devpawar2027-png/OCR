# Universal Dynamic Document Text Extractor & Form Builder

A reliable, production-oriented document text extraction system that automatically analyzes any uploaded PDF or image (English, Gujarati, or mixed) and dynamically generates an editable form matching its actual content and layout.

**Critical Rule:** Never uses a fixed form schema. Every document dynamically generates its own fields, sections, and tables at runtime.

---

## 1. Features

- **Dynamic Form Generation:** Automatically determines document type, sections, variable-length tables, and input types (`text`, `number`, `date`, `currency`, `checkbox`, `textarea`).
- **Layout-Aware PDF Extraction:** Uses Poppler `pdftotext` with layout preservation for text-based PDFs.
- **High-Resolution Multipage OCR:** Uses Poppler `pdftoppm` / Chromium PDFium engine at 300 DPI combined with Tesseract OCR supporting English (`eng`) and Gujarati (`guj`) language packs.
- **Image Preprocessing:** Automatic EXIF orientation normalization, grayscale conversion, and contrast enhancement.
- **Deep AI Structured Output:** Supports OpenAI API (`gpt-4o-mini`, `gpt-4o`) with strict JSON schema enforcement, combined with a built-in semantic fallback parser for offline resilience.
- **Data Integrity & Human Verification:** Preserves original OCR recognized text separately from user edits. Flags ambiguous fields for human review (`verification_required: true`).
- **Preserved Two-Panel Layout:**
  - **Left Panel:** Upload dropzone, document metadata bar, regional Gujarati numeral keypad chips, dynamic form fields, and 5 multi-view inspection tabs.
  - **Right Panel:** Live document preview with PDF.js page-by-page navigation (All Pages, Single Page, Range, Custom) and zoom controls (Fit, 90%, 100%, 125%).
- **5 Inspection & Editing Tabs:**
  1. **Extracted Data:** Dynamic editable form with collapsible section cards and tables with add/remove row controls.
  2. **Layout View:** Interactive token blocks mapped by section and page.
  3. **Plain Text:** Raw recognized text with page switcher, live search filter, and clipboard copy.
  4. **JSON Data:** Live formatted JSON viewer updating in real-time as fields are edited.
  5. **Compare:** Side-by-side diff table comparing original OCR recognized text vs. user edits.
- **Safe Persistence & Multi-Format Export:** Prepared statements with MySQL (or fallback JSON storage), exporting to formatted JSON, UTF-8 CSV with Excel BOM, and Plain Text.

---

## 2. Technology Stack & Prerequisites

- **PHP:** 8.1+ (Tested on PHP 8.2.12 with `curl`, `fileinfo`, `gd`, `mbstring`, `pdo_mysql`)
- **Web Server:** Apache (XAMPP) or PHP built-in web server (`php -S localhost:8000`)
- **Database:** MySQL / MariaDB (Database: `land_record_generator` or custom)
- **Tesseract OCR:** 5.4.0+ with `eng` and `guj` language data in `tessdata`
- **Poppler Utilities:** `pdftotext.exe`, `pdftoppm.exe`
- **Python (Optional Rendering Helper):** Python 3.10+ with `pypdfium2`
- **Frontend:** Vanilla JavaScript (ES6+), Vanilla CSS + Bootstrap 5.3 & Bootstrap Icons, PDF.js

---

## 3. Project Directory Structure

```
c:/OCR/
├── api/
│   ├── extract.php             # Upload processing and dynamic extraction endpoint
│   ├── save.php                # Save user-edited extraction results safely
│   ├── export.php               # Export data as JSON, CSV (Excel BOM), or TXT
│   └── view-file.php           # Safe document preview streaming (anti-traversal)
├── assets/
│   ├── css/
│   │   ├── style.css           # Master application design tokens & layout
│   │   └── extractor.css       # Dynamic form additions & tab styles
│   ├── js/
│   │   └── extractor.js        # Dynamic form builder, PDF.js preview & tabs
│   ├── fonts/                  # TrueType fonts (NotoSansGujarati, Nirmala, Lohit)
│   └── lib/pdfjs/              # PDF.js library & worker files
├── config/
│   └── database.php            # Environment loader & PDO MySQL connection
├── includes/
│   ├── DocumentExtractor.php   # Poppler PDF layout extractor & Tesseract OCR
│   ├── DynamicFormBuilder.php  # OpenAI structured intelligence & local parser
│   ├── Validator.php           # Mandatory JSON schema validator & integrity guard
│   └── helpers.php             # CSRF, security sanitizers, rate limiter, JSON responder
├── scripts/
│   └── migrate.php             # Database migration runner
├── storage/
│   ├── uploads/                # Randomized safe server-side storage
│   ├── tmp/                    # Processing scratchpad (auto-cleaned)
│   └── records/                # File-based JSON fallback persistence
├── tests/
│   ├── samples/                # Test documents (PDFs, images, corrupted, forbidden)
│   └── generate_test_samples.php # Sample asset generator
├── .env.example                # Example environment configuration
├── .env                        # Local active configuration
├── database.sql                # MySQL table schema
├── index.php                   # Two-panel interactive web application interface
├── run_tests.php               # Automated test runner (15 test scenarios)
└── README.md                   # Setup, configuration, and testing guide
```

---

## 4. Installation & Setup

### Step 1: Configure Environment Variables
Copy `.env.example` to `.env` and verify tool paths:

```ini
APP_NAME="Universal Dynamic Document Text Extractor"
APP_ENV=development
APP_URL=http://localhost/OCR
MAX_UPLOAD_SIZE=26214400 # 25MB

# OpenAI API Settings (Optional - Local semantic extractor runs seamlessly if omitted)
OPENAI_API_KEY=
OPENAI_MODEL=gpt-4o-mini
OPENAI_API_BASE=https://api.openai.com/v1

# Binary Paths
POPPLER_BIN_DIR="C:\Program Files\Git\mingw64\bin"
TESSERACT_BIN="C:\tesseract-ocr\tesseract.exe"
TESSDATA_PREFIX="C:\tesseract-ocr\tessdata"
PYTHON_BIN="C:\Users\ADMIN\AppData\Local\Programs\Python\Python314\python.exe"

# Database Settings
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=land_record_generator
DB_USER=root
DB_PASS=
```

### Step 2: Initialize Database Table
Run the migration script to create the `extracted_documents` table:

```bash
php scripts/migrate.php
```

### Step 3: Run the Application
Access through XAMPP Apache at:
```
http://localhost/OCR/index.php
```
Or start the built-in PHP development server:
```bash
php -S 127.0.0.1:8000 -t C:\OCR
```
And navigate to `http://127.0.0.1:8000`.

---

## 5. Mandatory JSON Output Contract

The extraction pipeline strictly conforms to the Section 7 contract:

```json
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
```

---

## 6. Running Automated Tests

Run the complete 15-scenario verification test suite:

```bash
php run_tests.php
```

### Verified Test Cases:
1. **English invoice** (Text-based multipage invoice extraction)
2. **Gujarati invoice** (Gujarati script, labels, and numerals)
3. **Mixed Gujarati-English receipt** (Receipt with dual languages)
4. **Land record** (Gujarat 7/12 format with survey numbers and areas)
5. **Certificate** (Award, recipient, dates, and signatories)
6. **Scanned multipage PDF** (Page boundaries & OCR retention)
7. **Text-based PDF** (Poppler layout preservation)
8. **Table with multiple rows** (Variable column and row extraction)
9. **Blurry image** (Confidence estimation & verification flags)
10. **Document with unfamiliar fields** (Dynamic schema generation without templates)
11. **Empty or corrupted PDF** (Safe error handling without unhandled exceptions)
12. **Invalid file upload** (Server-side MIME inspection & security rejection)
13. **Invalid AI response** (Strict schema validation & automatic normalization)
14. **Rate limiting** (Session-based request throttling)
15. **Editing and exporting final data** (Full save to database and export to JSON/CSV/TXT)

---

## 7. Security Measures

- **Server-Side MIME Inspection:** Verifies actual binary magic bytes using PHP `finfo` rather than untrusted client extensions.
- **Randomized Storage:** Server generates 16-byte random hex filenames (`bin2hex(random_bytes(16))`).
- **Path Traversal Protection:** All file requests strictly validated against `storage/uploads` using `realpath()` and `str_starts_with()`.
- **Command Injection Prevention:** Uses safe argument escaping (`escapeshellarg()`) and isolated `proc_open()` execution.
- **XSS Prevention:** All user-controlled and OCR strings escaped with `htmlspecialchars()` before DOM injection.
- **Data Integrity:** User edits update `edited_json` without overwriting the original recognized `raw_text`.
