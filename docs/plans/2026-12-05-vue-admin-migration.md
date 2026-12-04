# Migrasi Admin Panel Filament ke Inertia + Vue 3 (`shadcn-vue`) — Implementation Plan

> **For Agent:** Kerjakan secara bertahap per fase dengan checkpoint & verifikasi `php artisan test` + `npm run build` di akhir setiap fase. Jangan menghapus Filament sebelum Fase 5 selesai diverifikasi.

**Goal:** Mengganti seluruh panel admin Filament (`/admin`) dengan panel admin berbasis **Inertia 2 + Vue 3 + Tailwind CSS v3 + `shadcn-vue`** sambil mempertahankan 100% backend Laravel (Model, Eloquent, Services, Support, Activity Log, MySQL).

**Architecture:**
- Menggunakan **Strangler Pattern**: selama Fase 0–4, panel admin Vue baru berjalan di prefix sementara `/admin-v2` (middleware `auth` + `role:admin`) sehingga panel Filament `/admin` tetap aktif dan dapat dibandingkan secara paralel.
- Seluruh logika bisnis tetap memanggil Service yang sudah ada di `app/Services/*` dan helper di `app/Support/*` tanpa duplikasi aturan domain di controller.
- Komponen UI admin memakai **`shadcn-vue`** (mode JavaScript + Tailwind v3 + `reka-ui` + `lucide-vue-next`, warna primary `#0057B8` sesuai token `brand-600`) di `resources/js/Components/ui/*`, terpisah rapi dari halaman Dashboard Auditor (`/dashboard`) dan Input RQC (`/rqc`).
- Pada Fase 5 (Cutover), seluruh route dipindahkan ke `/admin`, login disatukan lewat `/login`, test Filament digantikan oleh `tests/Feature/Admin/*`, dan paket Filament dihapus setelah persetujuan user.

**Tech Stack:** PHP 8.3, Laravel 12, Inertia 2, Vue 3 (`<script setup>`), Vite 7, Tailwind CSS v3, `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `class-variance-authority`, `clsx`, `tailwind-merge`, `tailwindcss-animate`), ECharts (`vue-echarts`), PhpSpreadsheet, MySQL.

---

## Inventaris Fitur yang Dimigrasikan

| Modul | Sumber Filament Lama | Target Inertia + Vue 3 |
| :--- | :--- | :--- |
| **Dashboard Admin** | `Dashboard` + 8 Widget (`TodayOverview`, `RqcDefectTrendChart`, `TqcDefectTrendChart`, `TodayCellStatus`, `RecentTqcImports`, `AccessOverview`, `UsersOverview`, `RecentActivity`) | `Admin/DashboardController` → `Pages/Admin/Dashboard.vue` |
| **Akses & Pengaturan** | `UserResource`, `ManageRoles`, `SettingResource`, `ManageDashboardSettings` | `Admin/UserController`, `RoleController`, `SettingController`, `DashboardSettingController` |
| **Master Sederhana** | `AreaResource`, `CellResource`, `CtqTypeResource`, `ArticleResource`, `PurchaseOrderResource`, `UspGroupResource` | `Admin/AreaController`, `CellController`, `CtqTypeController`, `ArticleController`, `PurchaseOrderController`, `UspGroupController` |
| **Master Model & Setup CTQ** | `ModelResource` (+ `ProcessesRelationManager`, `CellsRelationManager`, `UspGroupsRelationManager`), `ModelProcessResource` (+ `DefectsRelationManager`) | `Admin/ModelController`, `ModelProcessController` → `Pages/Admin/Models/*` |
| **Modul RQC** | `RqcInspectionResource` (List + Tab Model + Ekspor XLSX + View + Create + Edit + Delete/Bulk), `ImportRqc` | `Admin/RqcInspectionController`, `RqcImportController` → `Pages/Admin/Rqc/*` |
| **Modul TQC** | `ImportTqc`, `TqcImportResource`, `TqcInspectionResource`, `TqcDailyCheckResource` (+ 2 RelationManager) | `Admin/TqcImportController`, `TqcInspectionController`, `TqcDailyCheckController` → `Pages/Admin/Tqc/*` |

---

## Fase 0 — Fondasi `shadcn-vue`, Layout Admin & Komponen Reusable

**Tujuan:** Menyiapkan `shadcn-vue` (Tailwind v3, mode JS), layout admin baru, komponen UI reusable, dan route `/admin-v2` tanpa mengubah tampilan Dashboard Auditor maupun `/rqc`.

### Task 0.1: Konfigurasi `shadcn-vue` & Alias Vite
**Files:**
- Modify: `package.json`, `vite.config.js`, `tailwind.config.js`, `resources/css/app.css`
- Create: `jsconfig.json`, `components.json`, `resources/js/lib/utils.js`

**Langkah:**
1. Pasang dependency frontend: `reka-ui`, `lucide-vue-next`, `class-variance-authority`, `clsx`, `tailwind-merge`, `tailwindcss-animate`.
2. Tambah alias `@` → `resources/js` di `vite.config.js` dan `jsconfig.json`.
3. Tambah CSS variables tema `shadcn-vue` di `resources/css/app.css` (`--primary` memakai `#0057B8` / `212 100% 36%`) dan daftarkan warna/radius/animasi di `tailwind.config.js` **tanpa** menghapus warna `brand` lama dan **tetap** di Tailwind v3.
4. Buat `resources/js/lib/utils.js` berisi helper `cn(...inputs)`.
5. Verifikasi `npm run build` berjalan sukses tanpa error.

### Task 0.2: Komponen Dasar `shadcn-vue`
**Files:**
- Create: `resources/js/Components/ui/*`:
  - `Button.vue`, `Badge.vue`, `Card.vue` (+ Header/Title/Description/Content/Footer)
  - `Input.vue`, `Textarea.vue`, `Label.vue`, `Checkbox.vue`, `Switch.vue`
  - `Select.vue`, `Dialog.vue`, `AlertDialog.vue`, `Sheet.vue`
  - `Table.vue`, `Tabs.vue`, `DropdownMenu.vue`, `Separator.vue`, `Skeleton.vue`, `Toast.vue`

### Task 0.3: `AdminLayout.vue` & Komponen Admin Reusable
**Files:**
- Create: `resources/js/Layouts/AdminLayout.vue`
- Create: `resources/js/Components/Admin/DataTable.vue` (server-side sort, search, pagination, bulk select)
- Create: `resources/js/Components/Admin/FilterBar.vue`
- Create: `resources/js/Components/Admin/ConfirmDialog.vue`
- Create: `resources/js/Components/Admin/SearchableSelect.vue`
- Create: `resources/js/Components/Admin/PageHeader.vue`
- Create: `routes/admin.php` (dimuat dari `routes/web.php` dengan prefix sementara `admin-v2`, middleware `['auth', 'active', 'role:admin']`)
- Test: `tests/Feature/Admin/AdminAccessTest.php`

**Kriteria Selesai Fase 0:**
- Admin dapat membuka `/admin-v2` dan melihat shell `AdminLayout.vue` (sidebar collapsible, grup navigasi RQC / TQC / Setup CTQ / Master / Akses / Pengaturan, tombol pintasan Dashboard Auditor, user menu, flash toast).
- Roving & Auditor ditolak (`403`), guest diarahkan ke `/login`.
- `npm run build` dan `php artisan test` lulus 100%.

---

## Fase 1 — Dashboard Admin, Akses & Pengaturan

**Tujuan:** Memigrasikan halaman utama `/admin-v2`, manajemen pengguna/peran, pengaturan domain, dan pengaturan tampilan dashboard.

### Task 1.1: Dashboard Admin (8 Widget + Filter Bersama)
**Files:**
- Create: `app/Http/Controllers/Admin/DashboardController.php`
- Create: `resources/js/Pages/Admin/Dashboard.vue`
- Create: `resources/js/Components/Admin/Dashboard/*` (StatCards, DefectTrendChart memakai `vue-echarts`, TodayCellStatusTable, RecentTqcImportsTable, UsersOverviewTable, RecentActivityList)
- Test: `tests/Feature/Admin/AdminDashboardTest.php`

**Aturan:**
- Filter bersama: `model_id`, `cell_id`, `from`, `to` (bawaan 14 hari terakhir, tersimpan di URL, tombol Reset).
- Memakai `DashboardFilters::forDates`, `AuditDashboardService`, `TqcDashboardService`, dan `dashboard_settings` (ambang harian).

### Task 1.2: Pengguna (`Users`) & Peran (`Roles`)
**Files:**
- Create: `app/Http/Controllers/Admin/UserController.php`, `app/Http/Requests/Admin/StoreUserRequest.php`, `app/Http/Requests/Admin/UpdateUserRequest.php`
- Create: `app/Http/Controllers/Admin/RoleController.php`
- Create: `resources/js/Pages/Admin/Users/Index.vue`, `Form.vue`
- Create: `resources/js/Pages/Admin/Roles/Index.vue`
- Test: `tests/Feature/Admin/AdminUserTest.php`

**Aturan:**
- Multi-select penugasan Model RQC (`model_user`) hanya tampil untuk role `roving`.
- Akun sendiri tidak bisa diturunkan perannya, dinonaktifkan, atau dihapus.
- User yang punya `rqc_inspections` diblokir hapus lewat `MasterDeletion`.

### Task 1.3: Pengaturan Domain (`Settings`) & Tampilan Dashboard (`DashboardSettings`)
**Files:**
- Create: `app/Http/Controllers/Admin/SettingController.php`, `DashboardSettingController.php`
- Create: `resources/js/Pages/Admin/Settings/Index.vue`, `resources/js/Pages/Admin/DashboardSettings/Edit.vue`
- Test: `tests/Feature/Admin/AdminSettingsTest.php`

**Kriteria Selesai Fase 1:**
- Seluruh test Fase 1 + test lama lulus, `npm run build` bersih.

---

## Fase 2 — Master Data & Setup CTQ

**Tujuan:** Memigrasikan seluruh CRUD Master dan konfigurasi Setup CTQ per model.

### Task 2.1: Master Sederhana (`Areas`, `Cells`, `CtqTypes`, `Articles`, `PurchaseOrders`, `UspGroups`)
**Files:**
- Create: Controller + Form Request di `app/Http/Controllers/Admin/` dan `app/Http/Requests/Admin/`
- Create: Halaman Vue di `resources/js/Pages/Admin/Master/{Areas,Cells,CtqTypes,Articles,PurchaseOrders,UspGroups}.vue`
- Test: `tests/Feature/Admin/AdminMasterTest.php`

**Aturan:**
- Semua hapus master memakai `MasterDeletion` (tampilkan alasan blokir bila masih dipakai, bukan error FK).
- `Articles` mendukung pemetaan/pindah model; `UspGroups` mendukung pemetaan defect TQC milik model (`usp_group_tqc_defects`).

### Task 2.2: Model & Setup CTQ (`Models` + Tab Proses/Defect, Cell, USP + Duplikat Setup)
**Files:**
- Create: `app/Http/Controllers/Admin/ModelController.php`, `ModelProcessController.php`
- Create: `resources/js/Pages/Admin/Models/Index.vue`, `Edit.vue` (tab Info & Foto, tab Proses + Status per Area + Defect per Proses, tab Cell `model_cell`, tab USP)
- Create: `resources/js/Pages/Admin/Processes/Index.vue` (daftar proses lintas model + filter model/area + bulk aktif/nonaktif)
- Test: `tests/Feature/Admin/AdminModelSetupTest.php`

**Aturan:**
- Unggah/hapus foto model (`photo_path`, disk `public`, folder `model-images`).
- Aksi duplikat setup antar model memakai `ModelSetupService`.
- Bulk aktif/nonaktif model & proses, serta aksi **Status per area**.

**Kriteria Selesai Fase 2:**
- Seluruh CRUD Master + Setup CTQ bekerja penuh dan teruji.

---

## Fase 3 — Modul RQC

**Tujuan:** Memigrasikan pengelolaan Input Data RQC dan Unggah RQC (XLSX/XLS/CSV).

### Task 3.1: Input Data RQC (Daftar, Tab Model, Ekspor XLSX, Detail, Tambah/Koreksi, Hapus)
**Files:**
- Create: `app/Http/Controllers/Admin/RqcInspectionController.php`, `app/Http/Requests/Admin/StoreRqcInspectionRequest.php`, `UpdateRqcInspectionRequest.php`
- Create: `resources/js/Pages/Admin/Rqc/Index.vue`, `Show.vue`, `Create.vue`, `Edit.vue`
- Test: `tests/Feature/Admin/AdminRqcInspectionTest.php`

**Aturan:**
- Tab per model aktif yang punya data + tab "Semua Model", filter tanggal/checking time/cell/model/area/roving.
- Tombol **Ekspor XLSX** memakai `RqcExportBuilder` mengikuti tab & filter aktif.
- Tambah & koreksi wajib memakai `RqcInspectionService::create` / `update` (multi-area, detail per defect, model & qty check terkunci saat koreksi, penugasan model roving saat input baru, peringatan target > 2 sesi/cell).
- Hapus satuan & massal tercatat di `activity_log`.

### Task 3.2: Unggah RQC (`/admin-v2/rqc-import`)
**Files:**
- Create: `app/Http/Controllers/Admin/RqcImportController.php`
- Create: `resources/js/Pages/Admin/Rqc/Import.vue`
- Test: `tests/Feature/Admin/AdminRqcImportTest.php`

**Aturan:**
- Unduh template XLSX (`RqcTemplateBuilder`), Pratinjau tanpa tulis DB (`RqcImportService::preview`), Impor (`RqcImportService::import`).

**Kriteria Selesai Fase 3:**
- Seluruh alur RQC admin (input, koreksi, hapus, ekspor XLSX, impor XLSX) teruji dan sejajar dengan fitur Filament.

---

## Fase 4 — Modul TQC

**Tujuan:** Memigrasikan seluruh modul TQC (Unggah, Riwayat Unggah, Data TQC, Kalender Produksi TQC).

### Task 4.1: Unggah TQC & Riwayat Unggah TQC
**Files:**
- Create: `app/Http/Controllers/Admin/TqcImportController.php`
- Create: `resources/js/Pages/Admin/Tqc/Import.vue`, `ImportsIndex.vue`, `ImportsShow.vue`
- Test: `tests/Feature/Admin/AdminTqcImportTest.php`

**Aturan:**
- Unduh template XLSX (`TqcTemplateBuilder`), Pratinjau & Impor (`TqcImportService`).
- Riwayat unggahan bisa dilihat detail baris gagalnya dan dihapus (cascade pemeriksaan/defect + bersihkan kalender `origin = file`, pertahankan `manual`).

### Task 4.2: Data TQC (Tabel Datar per Defect + Tambah/Ubah Manual)
**Files:**
- Create: `app/Http/Controllers/Admin/TqcInspectionController.php`
- Create: `resources/js/Pages/Admin/Tqc/InspectionsIndex.vue`
- Test: `tests/Feature/Admin/AdminTqcInspectionTest.php`

**Aturan:**
- Satu baris = satu defect, filter tanggal/cell/model/kategori, tampilkan jam aktual dari kode ERP.
- Modal **Tambah defect** (`origin = manual`), **Ubah defect**, dan **Ubah header** (tercatat di activity log).

### Task 4.3: Kalender Produksi TQC
**Files:**
- Create: `app/Http/Controllers/Admin/TqcDailyCheckController.php`
- Create: `resources/js/Pages/Admin/Tqc/CalendarIndex.vue`, `CalendarShow.vue`
- Test: `tests/Feature/Admin/AdminTqcCalendarTest.php`

**Aturan:**
- Aksi **Sinkronkan kalender TQC** memakai `TqcCalendarSyncService`.
- Edit target/jam kerja, hapus hari non-produksi, detail hanya-baca tab Pemeriksaan TQC + Defect TQC.

**Kriteria Selesai Fase 4:**
- Seluruh modul TQC bekerja penuh dan teruji.

---

## Fase 5 — Cutover, Verifikasi Penuh & Pembersihan Filament

**Tujuan:** Mengalihkan `/admin` sepenuhnya ke Inertia + Vue 3 dan membersihkan kode/paket Filament setelah seluruh fitur terverifikasi.

### Task 5.1: Cutover Route `/admin` & Login Satu Pintu
- Pindahkan prefix `routes/admin.php` dari `admin-v2` ke `admin`.
- Pastikan `/admin/login` redirect ke `/login` (satu pintu login NIK/email untuk semua role).
- Pastikan link navigasi dari Dashboard Auditor menuju `/admin` mengarah ke panel Vue baru.

### Task 5.2: Pembersihan Filament & Dokumentasi Keputusan
- Hapus `app/Filament/*`, `app/Providers/Filament/AdminPanelProvider.php`, `resources/views/filament/*`, `tests/Feature/Filament/*`, dan registrasi provider di `bootstrap/providers.php`.
- Hapus `filament/filament` & `orion/filament-greeter` via `composer remove`.
- Tambah keputusan arsitektur baru di `docs/decisions/0013-admin-inertia-vue.md` (dengan persetujuan user) dan perbarui `AGENTS.md`.
- Verifikasi akhir: `composer test` / `php artisan test`, `./vendor/bin/pint --test`, dan `npm run build`.
- Merge branch `feat/vue-admin` ke `main` dan bersihkan worktree `.worktrees/vue-admin`.
