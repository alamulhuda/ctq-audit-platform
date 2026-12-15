# AGENTS.md

Panduan untuk AI coding agent di repo ini. Baca ini dulu sebelum mengubah kode.

## Proyek

Dashboard **CTQ Audit** (RQC + TQC + CTQ Document) untuk lini produksi sepatu. Menggantikan Looker Studio + AppSheet.
Satu aplikasi **AdonisJS v6 (TypeScript)** monorepo:

- **Inertia + Vue (`shadcn-vue`)** `/admin` — admin: setup CTQ, input RQC atas nama roving, impor/ekspor RQC & TQC, kalender produksi, CTQ Document, akses, pengaturan, & notifikasi RQC.
- **Inertia + Vue** `/` — dashboard auditor (RQC, TQC, gabungan, Defect CTQ, Immediate Action).
- **Inertia + Vue** `/ctq-documents` & `/d/*` — portal CTQ Document + endpoint QR Barcode (wajib login + otorisasi model).
- **Inertia + Vue** `/rqc` — input RQC + riwayat untuk roving (mobile-first, PWA).

Dokumen acuan ada di `docs/`:

- `docs/prd/` — PRD (sumber kebutuhan)
- `docs/database/` — skema database (HTML)
- `docs/decisions/` — keputusan arsitektur & domain yang sudah dikunci
- `docs/plans/` — dokumen desain & rencana migrasi

Jangan ubah keputusan domain di `docs/decisions/` tanpa persetujuan user.

## Stack

- Node.js 22+, TypeScript 5.8, **AdonisJS v6** (`@adonisjs/core`, `@adonisjs/lucid`, `@adonisjs/auth`, `@adonisjs/session`, `@adonisjs/shield`, `@vinejs/vine`)
- **PostgreSQL** (`pg` + Lucid ORM); seluruh kode PHP/Laravel/Filament/MySQL lama sudah dihapus (lihat `docs/decisions/0013-admin-inertia-vue.md` dan `docs/decisions/0014-migrasi-adonisjs-postgresql.md`)
- Inertia 2 (`@inertiajs/vue3`) + Vue 3 + Vite 6 + Tailwind CSS v3 + `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `@unovis/vue` untuk chart admin)
- ECharts (`vue-echarts`) untuk dashboard auditor
- `exceljs` & `csv-parse` untuk impor/ekspor XLSX/CSV
- `qrcode` & `archiver` untuk QR Code & unduhan bundel `.zip` CTQ Document
- Japa (`@japa/runner`) untuk unit & functional test

## Perintah

```bash
npm run dev              # AdonisJS server + Vite HMR
npm run build            # Build produksi (TypeScript + Vite)
npm run start            # Jalankan hasil build produksi
npm run test             # Jalankan test suite (Japa)
npm run typecheck        # Cek tipe TypeScript (tsc --noEmit)
npm run lint             # Cek ESLint
npm run format           # Format kode dengan Prettier
npm run tunnel           # Demo via cloudflared
npm run tunnel:tailscale # Demo via Tailscale Funnel
node ace migration:run   # Jalankan migrasi database PostgreSQL
node ace db:seed         # Jalankan seeder
```

## Arsitektur

- Model Lucid di `app/models/`, migration di `database/migrations/`, seeder di `database/seeders/`.
- Route didefinisikan di `start/routes.ts`, middleware terdaftar di `start/kernel.ts` dan disimpan di `app/middleware/`.
- Controller publik/portal/dashboard/RQC di `app/controllers/`, controller admin di `app/controllers/admin/`.
- Logika domain, agregasi dashboard, impor/ekspor, dan helper penyimpanan berada di `app/services/`.
- Halaman Vue di `resources/js/Pages/` (admin di `resources/js/Pages/Admin/`, halaman error 403/404 di `resources/js/Pages/Errors/`), komponen di `resources/js/Components/`, layout di `resources/js/Layouts/`.
- Penyimpanan file lokal di `storage/uploads/` melalui `StorageService` (wajib login di `/storage/*` dengan pengecekan path kanonik dan hak akses folder/model).
- Jangan edit `node_modules/` atau `build/`.
- Jangan tambah paket tanpa alasan jelas; cek `docs/decisions/` dulu.

## Auth & role

- Login satu field: **NIK atau email** di `/login` (`AuthController`), dengan rate limiting dan redirect otomatis ke `intended_url` setelah login.
- `users.nik` unik, `email` tetap ada, ada `is_active`, `can_access_dashboard`, dan `can_access_documents`.
- Role: `roving`, `admin`, `auditor`, `document`.
- `roving` = hanya `/rqc` (pilih model, input, riwayat sendiri). Tanpa dashboard dan tanpa akses CTQ Document.
- `auditor` = read-only pada dashboard Vue dan/atau portal CTQ Document sesuai flag akses (`can_access_dashboard`, `can_access_documents`) serta pembatasan model via pivot `model_user`.
- `document` = mengelola CTQ Document di `/admin/ctq-documents*` dan melihat portal `/ctq-documents*` (tanpa akses menu admin lain atau dashboard RQC/TQC).
- `admin` = akses penuh: seluruh panel `/admin`, dashboard Vue, portal CTQ Document, dan input RQC atas nama roving.
- Akses `/admin/*` (selain `/admin/ctq-documents*`): **hanya `admin`** (`EnsureAdminMiddleware`).
- Endpoint QR `/d/*` (`PublicCtqDocumentController`): **wajib login** + `EnsureDocumentViewerMiddleware` + verifikasi `user.canViewModel(doc.modelId)`.

## Aturan domain (jangan diubah tanpa keputusan baru)

- Setup dashboard (tampilan) terpisah dari setup input RQC: parameter tampilan di `dashboard_settings`, parameter domain di `settings`.
- RQC: input roving, sampel per proses mengikuti **`qty_check_default` setup CTQ** (bawaan 20 pcs, bukan pasang). Sampel sesi = **jumlah qty check seluruh proses aktif dari area yang dipilih (bisa lebih dari satu area)**; area tidak menambah sampel dan bukan dimensi laporan. Lihat `docs/decisions/0009` dan `docs/decisions/0011`.
- Detail defect disimpan per `rqc_item_defect`: foto defect, action plan, foto action plan, root cause, corrective, dan stop line. Action plan dan root cause wajib saat qty defect > 0; foto opsional. Kolom detail item-level hanya legacy mirror (findings dashboard membaca per defect dengan fallback ke mirror). Lihat `docs/decisions/0010`.
- Sesi RQC dapat memilih beberapa area sekaligus. Keunikan sesi = roving + tanggal + checking time + cell, bukan area. Area disimpan di pivot `rqc_inspection_areas`; target tetap 2 sesi per cell. Koreksi bebas menambah/menghapus area; menghapus area menghapus item/defect area itu dan minimal satu area harus tersisa. Lihat `docs/decisions/0011`.
- `checking_time` = **label Checking Time** (`Pagi`/`Sore`), bukan shift, jam, atau waktu aktual. Jam kerja tidak konstan dan tidak divalidasi; roving bebas memilih sesi. Roving boleh mengoreksi sesi miliknya (sesi, cell, PO, area, item); tanggal dan model terkunci. Lihat `docs/decisions/0007` dan `0011`.
- Target RQC = 2 sesi per cell per hari (Pagi dan Sore); satu roving per cell dengan handover diperbolehkan. Sampel tiap sesi mengikuti jumlah qty check seluruh proses. Sesi ke-3 dan seterusnya tetap disimpan tetapi diberi peringatan target terlampaui. Area (statistik, filter, grafik) tidak dipakai di laporan dashboard; panel proses tetap dikelompokkan per area setup. Lihat `docs/decisions/0008` dan `docs/decisions/0009`.
- Input RQC roving lewat `/rqc` (`RqcInputController`), admin lewat `/admin/rqc-inspections` (`AdminRqcInspectionController`).
- Kedua jalur wajib memakai `RqcInspectionService`; jangan duplikasi aturan di controller/form.
- `rqc_inspections.user_id` = roving yang diinspeksi (termasuk saat admin input); `created_by` = admin yang mengetik. Sesi unik per roving/tanggal/waktu/cell; area tidak lagi menjadi bagian kunci unik.
- Model tanpa `model_processes` aktif tidak muncul di daftar roving; area di form diambil dari setup model itu, bukan seluruh tabel `areas`.
- Roving hanya bisa input model yang ditugaskan admin lewat pivot `model_user`. Roving tanpa penugasan tidak bisa input apa pun; input admin atas nama roving mengikuti penugasan yang sama, sedangkan koreksi sesi lama tetap bebas. Lihat `docs/decisions/0006`.
- Model nonaktif (`models.is_active = false`) hilang dari picker model roving, form input RQC, dan tab Riwayat RQC; riwayatnya tetap ada di tab "Semua model" dan tetap bisa dikoreksi admin. Lihat `docs/decisions/0005`.
- RQC defect rate = **total defect / sampel sesi**, dengan sampel sesi = jumlah qty check proses. Area bukan dimensi laporan.
- TQC: penyebut **960 per cell per hari** (`tqc_daily_checks`), bukan dari kolom `qty_check` file.
- Pass rate = `1 − defect / sampel`. Jangan rata-ratakan persentase harian.
- Agregasi mingguan/bulanan: jumlahkan defect & sampel dulu, baru hitung.
- Master pass rate = `(RQC + TQC) / 2` (50:50).
- Gabungan pass rate = `1 − (defect RQC + defect TQC) / (sampel RQC + sampel TQC)`.
- Defect rate = `1 − pass rate`.
- Ambang: harian **20%**, mingguan **5%**.
- Minggu = **Senin–Jumat**; data Sabtu diabaikan dari mingguan.
- Cell bisa berganti model antar hari.

## Impor

- Format didukung: **CSV/XLSX** (`exceljs` + `csv-parse`). XLSX dibaca dari sheet aktif; file `.xls` yang sebenarnya CSV/HTML tetap didukung lewat fallback CSV.
- CSV: BOM UTF-8 + CRLF, bulan Indonesia (`02 Januari 2026`).
- Kolom 14 tanpa judul = `defect_code`; kolom 15 = qty defect; kolom 16 `qty_check` diabaikan untuk penyebut.
- PO alfanumerik (`902069753`, `MTF-0046039874`) — jangan buang karakter non-digit.
- Impor harus idempoten + preview + log baris gagal.
- Jangan commit file CSV/XLS produksi (lihat `docs/imports/.gitignore`).

## Konvensi kode

- Backend TypeScript: ikuti konvensi AdonisJS v6, ESLint, Prettier, dan lulus `npm run typecheck`.
- Vue: `<script setup>`, Composition API.
- Tailwind v3 (bukan v4).
- Validasi menggunakan VineJS validator (`@vinejs/vine`) dan service domain.
- Query agregasi dashboard memakai Lucid Query Builder dengan parameter binding (`?`), memanfaatkan index tanggal + cell + model.
- UI & pesan error boleh bahasa Indonesia.

## Ringkasan Fitur Terimplementasi

- **Fondasi & Migrasi AdonisJS + PostgreSQL**: seluruh aplikasi (auth NIK/email, RBAC, master setup, RQC, TQC, dashboard auditor, panel admin `shadcn-vue`, CTQ Document, notifikasi, activity log, PWA mobile) berjalan di AdonisJS v6 + PostgreSQL dengan test suite Japa.
- **Setup Master & CTQ**: `models`, `areas`, `cells`, `ctq_types`, `articles` (pivot `article_model`), `purchase_orders`, `model_processes`, `process_defects`, `usp_groups`, `usp_group_tqc_defects`, `settings`, `dashboard_settings`, serta guard penghapusan (`MasterDeletionService`).
- **RQC (Mobile & Admin)**: input multi-area (`rqc_inspection_areas`), detail defect per defect (`rqc_item_defects`), foto defect & action plan, koreksi oleh roving maupun admin via `RqcInspectionService`, impor/ekspor XLSX, dan peringatan target 2 sesi/cell/hari.
- **TQC**: impor CSV/XLSX idempoten (termasuk layout ERP Defect Analysis), normalisasi nama factory (`FactoryName`), pemetaan artikel ke model, data defect datar + tambah/koreksi manual, riwayat unggah, dan sinkronisasi Kalender Produksi TQC (`tqc_daily_checks`).
- **Dashboard Auditor**: pemilih model di `/`, ringkasan CTQ di `/dashboard`, detail tipe CTQ `/dashboard/ctq/:ctqType`, RQC Inline `/dashboard/rqc`, TQC EOL `/dashboard/tqc`, Defect CTQ (USP) `/dashboard/defect-ctq`, dan halaman Immediate Action `/dashboard/rqc/immediate-action`.
- **CTQ Document & QR**: pengelolaan dokumen & assessment point di `/admin/ctq-documents`, portal `/ctq-documents`, endpoint QR `/d/*` wajib login + redirect ke URL tujuan + otorisasi model, halaman error Inertia `Errors/Forbidden` (403) dan `Errors/NotFound` (404), serta proteksi `/storage/*` berbasis path kanonik dan whitelist ekstensi upload.
