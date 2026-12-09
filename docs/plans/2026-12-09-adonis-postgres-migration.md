# Rencana Migrasi: Laravel + MySQL → AdonisJS v6 + PostgreSQL

Dokumen ini menjadi panduan bertahap untuk memigrasikan **CTQ Audit Dashboard** ke stack **Node.js (AdonisJS v6 + TypeScript) + PostgreSQL** di repo baru `ctq-audit-platform`, dengan mempertahankan hampir seluruh frontend **Vue 3 + Inertia + Tailwind 3 + `shadcn-vue` + ECharts + Unovis**.

> [!IMPORTANT]
> **Catatan Workspace & Prasyarat Lingkungan**
> 1. Eksekusi migrasi dilakukan di folder **`/Applications/MAMP/htdocs/ctq-audit-platform`** pada branch `migrate/adonis-postgres`, sementara repo Laravel lama di `/Applications/MAMP/htdocs/CTQ-AUDIT-DASHBOARD` tetap utuh sebagai acuan.
> 2. Target hosting: server lokal dengan runtime **Node.js** dan **PostgreSQL** native (tanpa Docker).
> 3. **Node.js `v24.17.0`** dan **npm `11.13.0`** sudah terpasang.

---

## Ringkasan Skala Migrasi

| Layer | Kondisi Saat Ini | Strategi di AdonisJS v6 |
|---|---|---|
| **Backend** | ~19.500 baris PHP (34 controller, 25 model, 8 service, 18 support, 51 migration) | Ditulis ulang terstruktur ke TypeScript (AdonisJS v6 + Lucid/Knex + VineJS) |
| **Frontend** | ~25.100 baris Vue 3 (122 file) | **Dipakai ulang hampir utuh** via `@adonisjs/inertia` |
| **Route Helper Frontend** | 88 pemanggilan `route()` Ziggy di 28 file | Diganti helper `route(name, params)` lokal berbasis map (minim edit di file Vue) |
| **Database** | MySQL (51 migration) | Dikonsolidasi menjadi skema awal PostgreSQL yang bersih |
| **Test Suite** | 29 file PHPUnit | Diporting bertahap ke Japa (test runner bawaan AdonisJS) |

---

## Fase Eksekusi

### Fase 0 — Persiapan Repo & Lingkungan
- [x] Buka workspace `/Applications/MAMP/htdocs/ctq-audit-platform` dan buat branch `migrate/adonis-postgres`.
- [x] Install & jalankan **PostgreSQL 16** lokal (Homebrew `postgresql@16`), buat database `ctq_audit` dan `ctq_audit_test`.
- [x] Gunakan repo `/Applications/MAMP/htdocs/CTQ-AUDIT-DASHBOARD` sebagai pembanding langsung agar struktur proyek AdonisJS bersih sejak awal.

### Fase 1 — Scaffold AdonisJS v6 + Integrasi Frontend Vue 3
- [x] Inisialisasi proyek **AdonisJS v6** (TypeScript, ESM) dengan paket inti:
  - `@adonisjs/lucid` + `pg` (PostgreSQL)
  - `@adonisjs/inertia` + `@adonisjs/vite` (Vue 3)
  - `@adonisjs/auth` + `@adonisjs/session` + `@adonisjs/shield` (CSRF)
  - `@adonisjs/drive` (local storage)
  - `@vinejs/vine` (validasi)
  - Library pendukung: `exceljs`, `csv-parse`, `archiver` (untuk download ZIP dokumen CTQ), `bcryptjs` (kompatibilitas hash `$2y$` Laravel).
- [x] Integrasikan folder `resources/js/` (122 file Vue, `shadcn-vue`, Tailwind 3, ECharts, Unovis, `qrcode`) dan template root `inertia_layout.edge`.
- [x] Buat helper `route(name, params)` di frontend sebagai pengganti Ziggy (menangani 88 pemanggilan di 28 file tanpa harus mengubah pola kode Vue).
- [x] Verifikasi `npm run dev` / `npm run build` jalan dan halaman `/login` berhasil tampil via Inertia.

### Fase 2 — Skema Database PostgreSQL & Migrasi Data
- [x] Konsolidasikan seluruh 51 migration Laravel menjadi skema PostgreSQL final yang bersih:
  - **Master & Setup**: `users`, `models`, `areas`, `cells`, `ctq_types`, `articles`, `purchase_orders`, `model_processes`, `process_defects`, `usp_groups`, `usp_group_tqc_defects`, `settings`, `dashboard_settings`.
  - **Pivot**: `model_user`, `model_cell`, `article_model`, `rqc_inspection_areas`.
  - **Transaksi RQC**: `rqc_inspections`, `rqc_items`, `rqc_item_defects`.
  - **Transaksi TQC**: `tqc_imports`, `tqc_inspections`, `tqc_defects`, `tqc_daily_checks`.
  - **Dokumen CTQ**: `ctq_documents`, `ctq_document_points`, `ctq_document_attachments`.
  - **Sistem**: `notifications`, `activity_log`.
- [x] Pasang seluruh index performa (`inspected_date + cell_id + model_id`, unique constraint sesi RQC & idempotensi TQC).
- [x] Buat model Lucid untuk 25 entitas (+ `ActivityLog` & `Notification`) beserta relasinya.
- [x] Siapkan script migrasi data **MySQL → PostgreSQL** (termasuk reset `SEQUENCE` auto-increment setelah impor).

### Fase 3 — Fondasi Backend (Auth, Role, Storage, Activity Log)
- [x] Porting auth (`routes/auth.php`): login 1 field (**NIK atau email**), cek `is_active`, logout, ganti password, profil.
- [x] Pastikan verifikasi hash bcrypt Laravel (`$2y$` → `$2b$`) agar akun lama tetap bisa login tanpa reset password.
- [x] Porting middleware akses:
  - `EnsureAdmin` (`/admin/*`)
  - `EnsureRoving` (`/rqc/*`)
  - `EnsureDashboardAccess` (`/`, `/dashboard/*`)
  - `EnsureDocumentManager` (`/admin/ctq-documents/*`)
  - `EnsureDocumentViewer` (`/ctq-documents/*`)
- [x] Konfigurasi shared props Inertia (`auth.user`, `flash`, `errors`, jumlah notifikasi belum dibaca).
- [x] Buat service fondasi:
  - `ActivityLogService` (pengganti `spatie/laravel-activitylog`)
  - `MasterDeletionService` (blokir hapus master yang masih dipakai relasi dengan pesan alasan)
  - Storage upload & serving aman untuk foto defect, foto action plan, dan lampiran dokumen CTQ.

### Fase 4 — Master Data, Setup CTQ, Akses & Pengaturan
- [x] Porting CRUD master: `Area`, `Cell`, `CtqType`, `Article`, `PurchaseOrder`, `UspGroup`.
- [x] Porting `ModelController` + `ModelSetupService` (duplikat setup antar model, bulk aktif/nonaktif, toggle status proses per area, sync `model_cell`).
- [x] Porting `ModelProcessController` (proses & defect per proses, bulk status).
- [x] Porting `UserController` (penugasan `model_user`, proteksi akun sendiri, blokir hapus jika punya riwayat RQC), `RoleController`, `SettingController`, dan `DashboardSettingController`.

### Fase 5 — Modul Dokumen CTQ & Portal QR Publik
- [x] Porting `Admin/CtqDocumentController` (CRUD dokumen, points, attachments, label groups, regenerate token 40 karakter).
- [x] Porting `CtqDocumentPortalController` (`/ctq-documents`, `/ctq-documents/:model`).
- [x] Porting `PublicCtqDocumentController` tanpa login (`/d/f/:token`, `/d/l/:token`, `/d/l/:token/zip`, `/d/m/:token`, `/d/m/:token/zip` menggunakan `archiver`).

### Fase 6 — Modul RQC (Roving Mobile, Admin RQC, Impor RQC, Notifikasi)
- [x] Porting `RqcInspectionService` sebagai satu-satunya jalur tulis:
  - Sesi multi-area (`rqc_inspection_areas`), unique slot `(user_id, inspected_date, checking_time, cell_id)`.
  - Snapshot `qty_check` & tipe CTQ saat sesi dibuat.
  - Detail per defect di `rqc_item_defects` (action plan & root cause wajib saat qty > 0) + legacy mirror.
  - Validasi penugasan model roving (`model_user`) dan peringatan saat target > 2 sesi/cell/hari.
  - Koreksi sesi (bebas tambah/hapus area, minimal 1 area tersisa, tercatat di activity log).
- [x] Porting `RqcInputController` (`/rqc/*`: model picker, wizard 3 langkah, `/rqc/input/cek-sesi`, riwayat & koreksi).
- [x] Porting `Admin/RqcInspectionController` (daftar, input atas nama roving + `created_by`, koreksi, bulk destroy, ekspor XLSX dengan `exceljs`).
- [x] Porting `Admin/RqcImportController` (`RqcImportService`) dan `Admin/NotificationController` (`/admin/notifications/*`).

### Fase 7 — Modul TQC (Impor ERP, Data TQC, Kalender Produksi)
- [x] Porting `TqcImportService` & `TqcTemplateBuilder` (`exceljs` + `csv-parse`):
  - Pemetaan header adaptif (layout ERP Defect Analysis + fallback 16 kolom).
  - Parsing tanggal bulan Indonesia, PO alfanumerik, normalisasi nama factory (`FactoryName`) & cell.
  - Pratinjau tanpa menulis, upsert idempoten, log baris gagal per unggahan.
- [x] Porting `TqcCalendarSyncService` (sinkronisasi dari artikel terpetakan, lindungi baris `manual`, cascade delete saat riwayat unggah dihapus).
- [x] Porting `Admin/TqcImportController`, `Admin/TqcInspectionController` (tabel datar 1 baris = 1 defect, tambah/ubah manual `origin = manual`, edit header), dan `Admin/TqcDailyCheckController`.

### Fase 8 — Dashboard Auditor & Dashboard Admin (Agregasi PostgreSQL)
- [x] Porting `DashboardFilters`, `DashboardPeriods`, dan `ModelCellVisibility` ke sintaks PostgreSQL:
  - `DATE_FORMAT(col, '%Y-%m-01')` → `TO_CHAR(col, 'YYYY-MM-01')`
  - `WEEKDAY(col)` → `(EXTRACT(ISODOW FROM col)::int - 1)`
  - `LIKE` → `ILIKE` untuk pencarian case-insensitive
  - Penyesuaian strict `GROUP BY` PostgreSQL.
- [x] Porting `AuditDashboardService`, `RqcDashboardService`, `TqcDashboardService`:
  - Aturan sampel RQC (`SUM(rqc_items.qty_check)` proses aktif), sampel TQC (`tqc_daily_checks`), pass rate `1 - defect/sampel`, Master 50:50, Gabungan, ambang harian 20% / mingguan 5%, Minggu Senin–Jumat, bucket **Week 1–5 per bulan**.
  - `findingRows()` untuk halaman `/dashboard/rqc/immediate-action`.
- [x] Porting `DashboardController` (auditor) dan `Admin/DashboardController` (widget harian, tren RQC/TQC, status cell hari ini, unggahan terbaru, aktivitas terakhir).

### Fase 9 — Uji Paritas, Test Suite & Persiapan Deployment
- [x] **Uji Paritas Data (Wajib)**: jalankan Laravel dan AdonisJS pada **snapshot data produksi/demo yang sama**, lalu cocokkan angka:
  - Pass rate & defect rate RQC, TQC, Master 50:50, dan Gabungan (harian, mingguan Week 1–5, bulanan).
  - Hasil pratinjau & impor file ERP TQC + sinkronisasi kalender.
  - Alur input & koreksi RQC roving + admin + ekspor XLSX.
- [x] Porting test suite domain kritis ke Japa (`ctq_audit_test`, PostgreSQL) + uji Chrome Browser QA seluruh halaman auditor, admin, & roving (`0` error).
- [ ] Siapkan panduan deploy native Node.js + PostgreSQL (systemd / PM2 + Nginx/Caddy reverse proxy) untuk tim IT.
- [ ] Update `AGENTS.md` / `docs/decisions/` di repo baru sesuai stack AdonisJS + PostgreSQL.
