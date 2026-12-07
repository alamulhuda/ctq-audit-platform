# Desain Fitur: CTQ Audit Document Portal & Admin Management

Tanggal: 2026-12-07
Status: Disetujui untuk implementasi

## 1. Tujuan

Menyediakan modul **CTQ Document** terpisah dari **CTQ Audit Dashboard** untuk menampilkan dokumen audit per model sepatu (Assessment Point 1–N, kriteria, hasil `YES`/`NO`/`N/A`, bukti gambar/screenshot, dan file lampiran PDF/XLSX/DOCX berlabel) dengan tampilan portal web modern lengkap dengan **QR Barcode** (per dokumen maupun global per model) dan **Export PDF**, sementara pengelolaan data & upload file dilakukan melalui panel `/admin`.

## 2. Arsitektur Data (3 Tabel Baru + 2 Kolom di `users`)

### `ctq_documents` (1 Model = 1 CTQ Document)
- `id`
- `model_id` (unique FK → `models.id`, cascade delete)
- `development_season` (string, nullable, mis. `SS27 / FW27`)
- `audit_reference_id` (string, nullable, mis. `PWI-CTQ-2026-0884`)
- `standard_code` (string, nullable, mis. `PW/QPP-13/F-01 Rev.A`)
- `audit_gate` (string, nullable, mis. `CS3 Pre-Production`)
- `overall_status` (string: `DRAFT`, `PASSED`, `FAILED`, default `DRAFT`)
- `public_token` (string 64, unique — untuk QR Global)
- `created_by`, `updated_by` (FK → `users.id`, nullOnDelete)
- `timestamps`

### `ctq_document_points` (Assessment Point bebas per model)
- `id`
- `ctq_document_id` (FK → `ctq_documents.id`, cascade delete)
- `point_number` (unsigned integer)
- `title` (string)
- `criteria` (text, nullable)
- `result` (string: `YES`, `NO`, `N/A`, default `YES`)
- `sort_order` (unsigned integer, default 0)
- `timestamps`

### `ctq_document_attachments` (Evidence per Point — gambar & file)
- `id`
- `ctq_document_point_id` (FK → `ctq_document_points.id`, cascade delete)
- `label` (string — diisi bebas oleh admin)
- `document_code` (string, nullable — mis. `SOP-QPP-13-F01-A`)
- `description` (text, nullable)
- `file_path` (string — disimpan di disk `public`, folder `ctq-documents/{document_id}/`)
- `original_name` (string)
- `mime_type` (string, nullable)
- `file_size` (unsigned big integer)
- `is_image` (boolean)
- `public_token` (string 64, unique — untuk QR per file)
- `sort_order` (unsigned integer, default 0)
- `uploaded_by` (FK → `users.id`, nullOnDelete)
- `timestamps`

### Penyesuaian `users`
- Role baru: `document` (selain `admin`, `roving`, `auditor`).
- Kolom baru di `users`:
  - `can_access_dashboard` (boolean, default `true`)
  - `can_access_documents` (boolean, default `true`)
- Pembatasan model untuk `auditor` memanfaatkan pivot `model_user`:
  - Jika `auditor` memiliki relasi di `model_user` → hanya model tersebut yang tampil & dapat dibuka (model lain `403`).
  - Jika kosong → dapat melihat semua model aktif.

## 3. Hak Akses (RBAC)

- **`admin`**: akses penuh (semua `/admin` termasuk CTQ Document, `/` Dashboard Audit, `/ctq-documents` Portal CTQ Document).
- **`document`**: login langsung ke `/admin/ctq-documents`. Hanya bisa mengelola CTQ Document di `/admin/ctq-documents*` dan melihat portal `/ctq-documents*`. Tidak dapat mengakses menu admin lain maupun Dashboard RQC/TQC.
- **`auditor`**: read-only, dibatasi oleh `can_access_dashboard`, `can_access_documents`, dan pivot `model_user` (jika diisi).
- **`roving`**: tetap hanya `/rqc`.

## 4. Rute & Fitur

### Admin (`/admin/ctq-documents*`, middleware `auth` + `EnsureDocumentManager`)
- `GET /admin/ctq-documents` — daftar CTQ Document + buat baru dari model aktif yang belum punya dokumen.
- `POST /admin/ctq-documents` — buat CTQ Document baru.
- `GET /admin/ctq-documents/{ctqDocument}/edit` — halaman editor (metadata, CRUD point + result, upload/edit/hapus evidence, regenerate token QR).
- `PUT /admin/ctq-documents/{ctqDocument}` — update metadata.
- `DELETE /admin/ctq-documents/{ctqDocument}` — hapus dokumen beserta file fisiknya.
- `POST /admin/ctq-documents/{ctqDocument}/regenerate-token` — buat ulang token QR global.
- `POST /admin/ctq-documents/{ctqDocument}/points` — tambah point.
- `PUT /admin/ctq-document-points/{point}` — ubah point.
- `DELETE /admin/ctq-document-points/{point}` — hapus point & filenya.
- `POST /admin/ctq-document-points/{point}/attachments` — upload evidence (max 20 MB, gambar & dokumen).
- `PUT /admin/ctq-document-attachments/{attachment}` — ubah label/kode/deskripsi.
- `DELETE /admin/ctq-document-attachments/{attachment}` — hapus evidence & file fisik.

### Portal Web (`/ctq-documents*`, middleware `auth` + `EnsureDocumentViewer`)
- `GET /ctq-documents` — halaman awal daftar kartu sepatu CTQ Document (terpisah dari `/`).
- `GET /ctq-documents/{model}` — halaman detail Assessment Point bergaya desain referensi (Top bar + Export PDF + Scan All Barcodes, Banner Navy, Tab Point + Search + Toggle All, Card Point + Galeri Gambar/Lightbox + Kartu Dokumen + Modal QR).

### Publik QR Download (Tanpa Login)
- `GET /d/f/{token}` — langsung mengunduh/membuka 1 file evidence.
- `GET /d/m/{token}` — halaman publik mobile-friendly daftar seluruh dokumen per Point + tombol Unduh Semua (`.zip`).
- `GET /d/m/{token}/zip` — mengunduh seluruh dokumen milik model dalam 1 file `.zip` terstruktur per Point (`01-Judul/file.ext`).
