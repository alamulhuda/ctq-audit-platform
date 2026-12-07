# AGENTS.md

Panduan untuk AI coding agent di repo ini. Baca ini dulu sebelum mengubah kode.

## Proyek

Dashboard **CTQ Audit** (RQC + TQC) untuk lini produksi sepatu. Menggantikan Looker Studio + AppSheet.
Satu aplikasi Laravel (monorepo):

- **Inertia + Vue (`shadcn-vue`)** `/admin` — admin: setup CTQ, input RQC atas nama roving, impor/ekspor RQC & TQC, kalender produksi, akses, pengaturan, & notifikasi RQC.
- **Inertia + Vue** `/` — dashboard auditor (RQC, TQC, gabungan).
- **Inertia + Vue** `/rqc` — input RQC + riwayat untuk roving (mobile-first).

Dokumen acuan ada di `docs/`:

- `docs/prd/` — PRD (sumber kebutuhan)
- `docs/database/` — skema 16 tabel (HTML)
- `docs/decisions/` — keputusan yang sudah dikunci

Jangan ubah keputusan di `docs/decisions/` tanpa persetujuan user.

## Stack

- PHP 8.3, Laravel 12
- Inertia 2 + Vue 3 + Vite 7 + Tailwind 3 + `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `@unovis/vue` untuk chart admin)
- MySQL (`ctq_audit`); jangan kembali ke SQLite
- ECharts (`vue-echarts`) untuk dashboard auditor
- `phpoffice/phpspreadsheet` untuk impor/ekspor XLSX
- `spatie/laravel-activitylog` untuk log aktivitas
- Sanctum & Filament **tidak dipakai** (sudah dihapus; lihat `docs/decisions/0013-admin-inertia-vue.md`)

## Perintah

```bash
composer dev          # serve + queue + pail + vite
composer tunnel       # demo via cloudflared (build aset + tunnel, Ctrl+C untuk berhenti)
npm run dev           # vite saja
php artisan serve     # server saja
php artisan test      # test suite
./vendor/bin/pint     # format PHP
php artisan migrate
php artisan db:seed --class=TqcDemoSeeder   # data demo TQC: unggahan CSV, data, kalender
php artisan make:filament-resource Nama --generate
php artisan make:filament-user
```

## Arsitektur

- Model di `app/Models`, migration di `database/migrations`, seeder di `database/seeders`.
- Controller Admin di `app/Http/Controllers/Admin`, route admin di `routes/admin.php` (middleware `EnsureAdmin`), halaman Vue admin di `resources/js/Pages/Admin`, komponen admin & `shadcn-vue` di `resources/js/Components/Admin` dan `resources/js/Components/ui`.
- Halaman Vue di `resources/js/Pages`, komponen di `resources/js/Components`, layout di `resources/js/Layouts`.
- Route web di `routes/web.php`; controller di `app/Http/Controllers`.
- Jangan edit `vendor/` atau `node_modules/`.
- Jangan tambah paket tanpa alasan jelas; cek `docs/decisions` dulu.

## Auth & role

- Login satu field: **NIK atau email** (Filament dan Vue `/login`).
- `users.nik` unik, `email` tetap ada, ada `is_active`.
- Role: `roving`, `admin`, `auditor`.
- `roving` = hanya `/rqc` (pilih model, input, riwayat sendiri). Tanpa dashboard.
- `auditor` = hanya dashboard Vue (read-only, tanpa create/edit/delete).
- `admin` = semuanya: panel Filament, dashboard Vue, input RQC atas nama roving.
- Akses panel Filament: **hanya `admin`**. Roving dan auditor ditolak di `/admin/login`.
- Akses dashboard Vue: `admin` + `auditor`.

## Aturan domain (jangan diubah tanpa keputusan baru)

- Setup dashboard (tampilan) terpisah dari setup input RQC: parameter tampilan di `dashboard_settings`, parameter domain di `settings`.
- RQC: input roving, sampel per proses mengikuti **`qty_check_default` setup CTQ** (bawaan 20 pcs, bukan pasang). Sampel sesi = **jumlah qty check seluruh proses aktif dari area yang dipilih (bisa lebih dari satu area)**; area tidak menambah sampel dan bukan dimensi laporan. Lihat `docs/decisions/0009` dan `docs/decisions/0011`.
- Detail defect disimpan per `rqc_item_defect`: foto defect, action plan, foto action plan, root cause, corrective, dan stop line. Action plan dan root cause wajib saat qty defect > 0; foto opsional. Kolom detail item-level hanya legacy mirror (findings dashboard membaca per defect dengan fallback ke mirror). Lihat `docs/decisions/0010`.
- Sesi RQC dapat memilih beberapa area sekaligus. Keunikan sesi = roving + tanggal + checking time + cell, bukan area. Area disimpan di pivot `rqc_inspection_areas`; target tetap 2 sesi per cell. Koreksi bebas menambah/menghapus area; menghapus area menghapus item/defect area itu dan minimal satu area harus tersisa. Lihat `docs/decisions/0011`.
- `checking_time` = **label Checking Time** (`Pagi`/`Sore`), bukan shift, jam,
  atau waktu aktual. Jam kerja tidak konstan dan tidak divalidasi; roving bebas
  memilih sesi. Roving boleh mengoreksi sesi miliknya (sesi, cell, PO, area,
  item); tanggal dan model terkunci. Lihat `docs/decisions/0007` dan `0011`.
- Target RQC = 2 sesi per cell per hari (Pagi dan Sore); satu roving per cell
  dengan handover diperbolehkan. Sampel tiap sesi mengikuti jumlah qty check
  seluruh proses. Sesi ke-3 dan seterusnya tetap disimpan tetapi diberi
  peringatan target terlampaui. Area (statistik, filter, grafik) tidak dipakai
  di laporan dashboard; panel proses tetap dikelompokkan per area setup. Lihat
  `docs/decisions/0008` dan `docs/decisions/0009`.
- Input RQC roving lewat Vue `/rqc` (`RqcInputController`), admin lewat Filament.
- Kedua jalur wajib memakai `RqcInspectionService`; jangan duplikasi aturan di controller/form.
- `rqc_inspections.user_id` = roving yang diinspeksi (termasuk saat admin input);
  `created_by` = admin yang mengetik. Sesi unik per roving/tanggal/waktu/cell;
  area tidak lagi menjadi bagian kunci unik.
- Model tanpa `model_processes` aktif tidak muncul di daftar roving; area di form
  diambil dari setup model itu, bukan seluruh tabel `areas`.
- Roving hanya bisa input model yang ditugaskan admin lewat pivot `model_user`.
  Roving tanpa penugasan tidak bisa input apa pun; input admin atas nama roving
  mengikuti penugasan yang sama, sedangkan koreksi sesi lama tetap bebas. Lihat
  `docs/decisions/0006`.
- Model nonaktif (`models.is_active = false`) hilang dari picker model roving,
  form input RQC (Vue & Filament), dan tab Riwayat RQC; riwayatnya tetap ada di
  tab "Semua model" dan tetap bisa dikoreksi admin. Lihat `docs/decisions/0005`.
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

- Trial: **CSV/XLSX**. XLSX dibaca dari sheet aktif; file `.xls` yang sebenarnya CSV/HTML tetap didukung lewat fallback CSV.
- CSV: BOM UTF-8 + CRLF, bulan Indonesia (`02 Januari 2026`).
- Kolom 14 tanpa judul = `defect_code`; kolom 15 = qty defect; kolom 16 `qty_check` diabaikan untuk penyebut.
- PO alfanumerik (`902069753`, `MTF-0046039874`) — jangan buang karakter non-digit.
- Impor harus idempoten + preview + log baris gagal.
- Jangan commit file CSV/XLS produksi (lihat `docs/imports/.gitignore`).

## Konvensi kode

- PHP: ikuti gaya Laravel + Pint.
- Vue: `<script setup>`, Composition API.
- Tailwind v3 (bukan v4).
- Validasi di Form Request / Filament schema, bukan di controller saja.
- Query agregasi dashboard pakai query builder/eloquent, index tanggal + cell + model.
- UI & pesan boleh bahasa Indonesia.

## Status

- **F0 selesai**: MySQL `ctq_audit`, auth NIK/email (Filament + Breeze), role, middleware dashboard, dependency (ECharts, PhpSpreadsheet, ActivityLog) terpasang. Test memakai MySQL `ctq_audit_test`.
- **F1 selesai**: 8 tabel master/setup (`models`, `areas`, `cells`, `ctq_types`, `purchase_orders`, `model_processes`, `process_defects`, `settings`), resource Filament, defect lewat relation manager, seeder contoh, activity log. `auditor` read-only; `settings` admin-only.
- **F2 selesai**: 3 tabel RQC (`rqc_inspections`, `rqc_items`, `rqc_item_defects`), form input Filament dari setup CTQ, snapshot tipe CTQ + qty check, qty defect otomatis, validasi qty <= qty check, sesi unik per roving/tanggal/waktu/cell/area, admin melihat semua.
- **F2.5 selesai**: role `auditor` (rename `pembaca`), panel Filament admin-only, input RQC Vue mobile-first di `/rqc` (model picker → wizard 3 langkah → riwayat), admin input atas nama roving + `created_by`, cek sesi duplikat sebelum isi, foto defect dikompres di klien.
- **F3 selesai**: dashboard RQC di `/dashboard` (ringkasan) dan `/dashboard/rqc` (panel area/proses, top defect, temuan). Filter bersama (tanggal, model, cell, area, PO) tersimpan di URL dengan rentang bawaan seluruh tanggal; periode agregasi (harian/mingguan/bulanan) dipilih otomatis dari panjang rentang. Sampel = sesi × 20, defect dijumlahkan dulu, minggu Senin–Jumat, ambang harian 20% / mingguan 5%, klik chart = filter area / fokus proses-defect. Chart mingguan memakai bucket **Week 1–5 per bulan** (1–7, 8–14, 15–21, 22–28, 29–akhir) dan menyembunyikan minggu tanpa sampel; Sabtu/Minggu tetap diabaikan dari agregasi mingguan. Setup dashboard dipisah dari setup input RQC: tabel `dashboard_settings` (satu baris global) + halaman admin `/admin/dashboard-settings` untuk jarak per titik/batang chart, ambang, batas baris panel area/detail/temuan, serta tampil/sembunyi widget per halaman. Minggu laporan dikunci Senin–Jumat. `settings` kini hanya parameter domain. Sisi TQC dan pass rate master dilengkapi pada F5.
- **F4 selesai**: 4 tabel TQC (`tqc_imports`, `tqc_inspections`, `tqc_defects`, `tqc_daily_checks`). Impor CSV/XLSX di `/admin/tqc-import` (pratinjau tanpa menulis, lalu impor; tombol **Unduh template XLSX** memakai `TqcTemplateBuilder` — sheet pertama `Data TQC` berisi header + 3 baris contoh yang lolos pratinjau, sheet `Petunjuk` diabaikan impor; method pratinjau bernama `runPreview` karena `preview` bentrok dengan properti publik `$preview` sehingga tidak pernah dipanggil Livewire). Nama factory dari file diseragamkan lewat `App\Support\FactoryName`: `F1`, `Factory 1`, dan `FACTORY-1` berkunci sama (`f1`), cell baru memakai ejaan factory yang sudah ada di master, migration `2026_12_01_000003_normalize_cell_factory_names` merapikan ejaan lama (cell dengan nama bentrok dibiarkan), dan template XLSX memakai contoh `Factory 1` serta dropdown Building/Cell dari master; nama cell dicocokkan tanpa peduli huruf besar/kecil, spasi berlebih, dan pemisah `-`/`_` (`F1 - 13` = `F1_13` = `F1-13`), pemetaan adaptif berbasis nama header + fallback urutan 16 kolom, tanggal bulan Indonesia, PO alfanumerik, upsert idempoten (tanggal + jam mulai + cell + PO + artikel + seq; defect per nama), duplikat persis diabaikan dan qty berbeda dijumlahkan, log baris gagal per unggahan. Layout ERP Defect Analysis (`Date`, `Time`, `Building`, `Cell`, `Model`, `Article`, `PO`, `Seq`, `Destination`, `Category`, `Defect Name`, `Defect`) dikenali: kolom `Defect` menjadi qty defect, `Qty` order diabaikan, `Building` menjadi factory, `Part` menjadi kode defect, dan kode `Time` seperti `A007` disimpan apa adanya di `time_start`; pratinjau menampilkan tabel pemetaan kolom. Data TQC (`/admin/tqc-inspections`) berupa **satu halaman datar: satu baris = satu defect** dengan kolom mengikuti export ERP dan filter tanggal/cell/model/kategori; asal baris (Impor/Manual) ditampilkan di tab Defect TQC pada Kalender Produksi; admin bisa **Tambah defect** manual (tanggal, kode jam, cell, PO, seq, kategori, nama/kode defect, qty; baris manual ditandai `origin = manual`, impor `origin = import`) dan mengoreksi lewat aksi **Ubah defect** (nama, kode, qty) dan **Header** (tanggal, kode jam, cell, PO, seq, kategori), koreksi tercatat di activity log dan tidak menimpa file sumber. TQC tidak punya dimensi tipe/CTQ type: kolom `Type` pada file lama diabaikan dan tidak disimpan. DB menyimpan kode jam ERP apa adanya (`A007`) sebagai kunci idempoten, tetapi tabel menampilkan jam aktual (`07:00`). Tidak ada halaman detail pemeriksaan maupun menu Defect TQC terpisah. Riwayat Unggah TQC (`/admin/tqc-imports`) bisa dihapus admin: penghapusan ikut menghapus pemeriksaan + defect unggahan itu (cascade) dan baris kalender `origin = file` untuk tanggal + cell + model yang tidak lagi dipakai pemeriksaan lain; baris kalender `manual` tetap dipertahankan dan penghapusan tercatat di activity log; Kalender Produksi TQC (`/admin/tqc-daily-checks`): **tidak dibuat otomatis saat impor**; admin menekan **Sinkronkan kalender TQC** setelah artikel dipetakan ke model. Sinkronisasi hanya memakai pemeriksaan yang artikelnya sudah dipetakan, tidak menimpa baris `manual`, dan menghapus baris `file` yang tidak lagi punya data. Tidak ada tombol tambah hari/periode manual. Admin hanya bisa mengoreksi target/jam kerja lewat edit atau menghapus baris yang bukan hari produksi, tanpa widget cakupan, dan halaman detail baris kalender menampilkan tab hanya-baca Pemeriksaan TQC + Defect TQC (relasi lewat tanggal + cell + model) tanpa kolom Tipe CTQ karena TQC tidak memakai dimensi itu. Penyebut = target/jam × jam kerja per tanggal (bawaan 960); tanggal tanpa baris dianggap tidak berproduksi dan tidak masuk penyebut.
- **F4.5 selesai**: pematangan admin RQC — koreksi sesi oleh admin (`/admin/rqc-inspections/{record}/edit`; model dan qty check dikunci supaya snapshot tipe CTQ/qty check tidak berubah, sedangkan area, qty defect, dan proses per item bisa dikoreksi), label dan field Area memisahkan proses antar area, proses bisa ditambah/dihapus/diganti, tab per model, filter roving, dan ekspor CSV yang mengikuti tab/filter aktif. Koreksi lewat `RqcInspectionService::update` dan tercatat di activity log. Admin juga bisa menghapus sesi dari daftar, menghapus massal beberapa sesi terpilih, maupun dari halaman koreksi; item, defect, dan area ikut terhapus lewat cascade dan penghapusan tercatat sebagai event `deleted`.
- **F5 selesai**: dashboard CTQ diperbarui — pass rate TQC, master 50:50, dan gabungan sampel tampil di `/dashboard` dan `/dashboard/tqc`; jumlah checking time per area dihitung dari pivot area sesi di RQC Inline; Defect CTQ, Week 1–5 per bulan, batas baris panel area, dan jarak titik/batang chart menjadi bagian dashboard. Desain dashboard auditor diperbarui.
- **Checking Time RQC**: `checking_time` dipakai sebagai label `Pagi`/`Sore`, bukan shift atau jam. Roving boleh mengoreksi sesinya sendiri (checking time, cell, PO, area, item) lewat `/rqc/riwayat/{id}/edit`; tanggal dan model terkunci, dan koreksi tercatat di activity log. Tidak ada jam aktual, window jam, atau auto-suggest berbasis waktu. Lihat `docs/decisions/0007` dan `0011`.
- **Target RQC per cell**: target 2 sesi per cell per hari, bukan per area. `TodayCellStatus` memakai ambang 2 sesi; sesi ke-3 tetap disimpan dengan peringatan target terlampaui (flash di Vue, notifikasi di Filament). Laporan area dihapus dari dashboard: statistik, filter, grafik area, dan KPI area pada panel proses; area tetap tersimpan sebagai atribut sesi dan dipakai di setup/input.
- **Sampel RQC per proses**: setiap proses memakai `qty_check_default` dari setup CTQ (bawaan 20 pcs); sampel sesi = jumlah qty check seluruh proses. Contoh 5 proses × 20 pcs = 100 pcs Pagi dan 100 pcs Sore. Snapshot item menyimpan nilai saat sesi dibuat. Dashboard Vue menjumlahkan `rqc_items.qty_check`; widget admin masih memakai aturan lama sampai disamakan. Lihat `docs/decisions/0009`.
- **Detail defect per defect**: foto defect, action plan, foto action plan, root cause, corrective, dan stop line disimpan di `rqc_item_defects`. Action plan dan root cause wajib saat qty > 0; foto opsional. Input Vue dan Filament memakai field per defect; riwayat, detail, infolist, dan CSV membacanya. Data lama di-backfill dari item-level untuk defect qty > 0; kolom item-level disimpan sebagai legacy mirror, dan findings dashboard membaca `rqc_item_defects` dengan fallback ke mirror. Lihat `docs/decisions/0010`.
- **Sesi RQC multi-area**: `rqc_inspection_areas` menyimpan daftar area sesi; unique slot `(user_id, tanggal, checking_time, cell_id)`. Input Vue/Filament memakai multi-select area; proses dan sampel diambil dari seluruh area terpilih. Koreksi bebas menambah/menghapus area; menghapus area menghapus item/defect-nya dan tercatat di activity log. Kolom lama `rqc_inspections.area_id` hanya legacy nullable; RQC Inline menghitung checking time per area dari pivot. Lihat `docs/decisions/0011`.
- **Pematangan admin setup**: proses dan defect per model diatur dari tab Proses di halaman edit model; duplikat setup antar model (`ModelSetupService`); hapus master yang masih dipakai diblokir dengan alasan (`MasterDeletion`), bukan error FK; bulk aktif/nonaktif model dan proses; filter model/area pada daftar proses; label Kalender Produksi TQC memakai bahasa Indonesia.
- **Akses admin**: grup navigasi **Akses** berisi Pengguna (`/admin/users`, `UserResource`) dan Peran (`/admin/roles`, hanya-baca). Admin bisa menambah roving/auditor, ubah nama/NIK/email, reset kata sandi (kosongkan bila tidak diubah), ubah peran, aktif/nonaktif, dan hapus user yang belum punya riwayat. Akun sendiri tidak bisa diturunkan perannya, dinonaktifkan, atau dihapus; user dengan `rqc_inspections` diblokir hapus lewat `MasterDeletion` dan diarahkan ke nonaktifkan.
- **Pembagian model roving**: pivot `model_user` + section "Model RQC" di form Pengguna (multi-select chip, hanya tampil untuk role roving), kolom badge ringkas + filter model di daftar Pengguna. Roving hanya melihat/membuka model yang ditugaskan; URL langsung ditolak 403. Admin input atas nama roving mengikuti penugasan yang sama, koreksi tetap bebas. Backfill migration menugaskan semua model aktif ber-setup ke roving lama. Lihat `docs/decisions/0006`.
- **Filter Factory/Cell per model**: opsi filter di dashboard auditor mengikuti pivot `model_cell` (tab **Cell** di halaman edit Model): cell aktif ditampilkan, cell nonaktif disembunyikan tanpa menghapus riwayat. Cell yang disembunyikan juga **tidak dihitung** di angka dashboard (sampel, defect, tren, panel, temuan, TQC) lewat `ModelCellVisibility`; kalau semua cell nonaktif dashboard kosong. Model yang belum punya penugasan memakai fallback relasi data (sesi `rqc_inspections` atau inspeksi TQC impor lewat PO); kalau data juga kosong, semua cell ditampilkan. Baris kalender produksi TQC **bukan** penanda relasi.
- **Status area per model**: tab **Proses** di halaman edit Model punya aksi **Status per area** untuk mengaktifkan/menonaktifkan semua proses satu area sekaligus. Area yang seluruh prosesnya nonaktif hilang dari input RQC dan dashboard model tersebut, sedangkan riwayatnya tetap tersimpan. Dashboard Vue hanya menjumlahkan item milik proses aktif (`model_processes.is_active`), sehingga total sampel/defect selalu sama dengan jumlah panel area/proses/tipe CTQ; item dari proses nonaktif tidak menambah angka dan tetap bisa dikoreksi lewat panel admin.
- **Fokus proses dari tipe CTQ**: kartu proses di `/dashboard/ctq/{ctqType}` menaut ke RQC Inline membawa `area_id`, `process_id`, dan filter aktif, sehingga pass rate proses di halaman itu sama dengan Consistency Audit di RQC Inline. RQC Inline menampilkan chip "Proses: <nama>" (✕ melepas fokus; ganti area juga melepas), dan `process_id` ikut memfilter ringkasan, tren pass rate, qty checking Pagi/Sore, detail defect, serta temuan. Chart Percentage Defect tetap memuat semua proses area dengan bar proses terpilih di-highlight. Proses yang tidak aktif/tidak cocok model atau area diabaikan.
- **Immediate Action (halaman)**: tombol Immediate Action di RQC Inline membuka `/dashboard/rqc/immediate-action` (bukan modal), membawa filter aktif termasuk `area_id` dan `process_id`. Halaman menampilkan tabel per defect: No, Date, Checking Time, Defect Name, Link Photo Defect, Process, Qty Checking, Qty Defect/Pcs, Defect Rate, Action Plan, Link Photo Action Plan; foto tampil sebagai thumbnail yang membuka lightbox (klik foto, tutup via tombol/Esc), dan detail diambil dari `rqc_item_defects` dengan fallback ke kolom item-level legacy. Filter rentang tanggal, cell, checking time, dan **Defect Name** (opsi dari `filterOptions.defects`) tersimpan di URL. Data dibangun `AuditDashboardService::findingRows()` (maks. 500 baris).
- **Dashboard admin**: `/admin` memakai halaman `App\Filament\Pages\Dashboard` (turunan Dashboard Filament + `HasFiltersForm`) dengan filter bersama: model, cell, dan rentang tanggal (bawaan 14 hari terakhir, tersimpan di sesi/URL; tombol Reset filter; panel filter selebar halaman). Widget membaca filter lewat `InteractsWithPageFilters` + trait `UsesDashboardFilters` yang membangun `DashboardFilters::forDates`, bukan URL dashboard auditor. `TodayOverview` menampilkan sesi RQC, defect rate RQC, defect rate TQC (penyebut dari kalender), dan cakupan kalender TQC bulan berjalan; deskripsi stat dipendekkan dan tiap stat memakai grafik kecil (`Stat::chart()`, 7 hari terakhir). `RqcDefectTrendChart` dan `TqcDefectTrendChart` masing-masing menampilkan tren defect rate harian RQC dan TQC sepanjang rentang filter plus garis ambang harian dari `dashboard_settings`, berdampingan sebagai dua widget terpisah; `TodayCellStatus` menampilkan status input hari ini per cell (0 sesi = belum, di bawah 2 sesi per cell = sebagian) agar cell yang kosong terlihat paling atas, berdampingan dengan `RecentTqcImports` (unggahan TQC terbaru + tautan detail). Keduanya 5 baris per halaman, kolom sekunder disembunyikan sebagai toggleable, baris bisa diklik (cell → daftar RQC hari ini terfilter; unggahan → detail), dan judul membawa badge jumlah cell belum input / unggahan gagal 7 hari. `AccessOverview` merangkum akun aktif per peran (admin, roving, auditor, plus jumlah nonaktif) dan tiap stat menaut ke daftar pengguna; `UsersOverview` menampilkan daftar pengguna (nama + NIK, peran, status aktif) dan `RecentActivity` menampilkan 5 jejak terakhir dari `activity_log` (perubahan master dan koreksi RQC) dengan badge aksi, objek yang bisa dibaca, dan daftar kolom yang berubah — keduanya berdampingan. Sidebar panel bisa diciutkan jadi rail ikon di desktop (`sidebarCollapsibleOnDesktop`) dan grup navigasi bisa dilipat.
- **Dashboard auditor (redesign)**: `/` menjadi pemilih model (grid kartu, pagination otomatis, KELUAR), `/dashboard` dashboard CTQ per model (total pass rate, daily pass rate CTQ, defect mingguan, panel RQC/TQC per area), `/dashboard/rqc` RQC Inline (area, checking time, consistency audit, pass rate, defect per proses, detail defect, qty checking Pagi/Sore, tombol Immediate Action), dan `/dashboard/tqc` TQC EOL (donut pass rate, tren pass rate harian, pita defect rate CTQ, defect terbanyak, serta qty checking dan qty defect). Layout memakai satu layar penuh tanpa scroll; CTQ type hanya menampilkan tipe yang dipakai model dan klik tipe membuka halaman `/dashboard/ctq/{ctqType}` (bukan modal) berisi proses per area (Assembly, Stitching, dst.) dengan kartu pass rate/defect rate per proses, plus filter rentang tanggal (preset 7/14/30/60 hari, pilihan `Semua tanggal` yang memakai tanggal data paling awal, atau rentang bebas) dan cell yang tersimpan di URL. Setting `chart_point_width` (bawaan 32 px) mengatur lebar minimum per tanggal/bar pada chart garis/batang; bila total lebarnya melebihi kartu, chart bisa digeser horizontal sehingga semua tanggal tetap tampil (tidak ada data yang dipotong). Donut, ringkasan, dan panel horizontal tetap memakai rentang filter penuh. Panel RQC/TQC hanya menampilkan `panel_row_limit` baris (bawaan 6); sisanya digabung menjadi baris **“Lainnya (n)”** dengan qty/rate agregat agar panel tidak sempit tanpa menghilangkan total. Sampel RQC memakai jumlah `rqc_items.qty_check`; TQC memakai kalender dan **tidak punya dimensi tipe CTQ** (filter tipe CTQ hanya mempersempit RQC, angka TQC selalu utuh). Service dashboard Vue terpisah dari widget admin (`AuditDashboardService`, `TqcDashboardService`). Foto model diunggah admin dari form Model (`photo_path`, disk `public`, folder `model-images`) dan ditampilkan di pemilih model serta header dashboard.
- **Defect CTQ (USP)**: tombol **Defect CTQ** di dashboard model membuka `/dashboard/defect-ctq` (per model). Tab mengikuti `usp_groups` milik model; satu proses hanya boleh masuk satu grup lewat `model_processes.usp_group_id`. Defect TQC dipetakan manual di `usp_group_tqc_defects` lewat **dropdown defect TQC milik model** (bisa beberapa baris; kode defect terisi otomatis) karena TQC tidak punya dimensi proses, sehingga angka TQC tiap tab berbeda. Setup tersedia di tab **USP** halaman edit Model dan menu **Setup CTQ → USP** (`UspGroupResource`), memakai form yang sama; `is_usp` tetap jadi badge input. RQC memakai sampel/defect proses grup dan selalu menampilkan baris **NO DEFECT** (qty 0) di chart Qty Defect; TQC memakai penyebut kalender dan hanya defect yang dipetakan. Filter tanggal + Factory/Cell memakai `DashboardFilters` yang sama dengan halaman dashboard lain (`usp_group` tersimpan di URL). Migration backfill membuat grup dari proses `is_usp` lama dan memetakan defect TQC yang namanya persis sama.
- **Master artikel & pemetaan TQC**: model punya banyak artikel lewat pivot `article_model` (satu artikel hanya satu model). Artikel dipilih dari form Model (multi-select, bisa buat baru) atau dipetakan/dipindah dari menu Master → Artikel. `purchase_orders.article_id` menyimpan artikel PO; `tqc_inspections.article_id` menyimpan artikel per baris TQC dan menjadi bagian kunci unik. Impor TQC mencocokkan model lewat artikel, bukan nama model di file (nama model TQC bisa berupa family). Artikel yang belum dipetakan tetap diimpor tetapi belum dihitung di dashboard sampai admin memetakan lalu menekan **Sinkronkan kalender TQC**; impor tidak lagi membuat kalender. Dua artikel dari model yang sama berbagi satu penyebut 960 per cell per model per hari. Dashboard Vue tetap per model tanpa filter artikel. Backfill membuat artikel dari `purchase_orders.article` lama dan memetakannya ke model PO. Lihat `docs/decisions/0012-artikel-dan-kalender-tqc.md`.
- Berikutnya: validasi angka dashboard terhadap Looker, parallel run, dan pembersihan legacy (kolom item-level/area). Catatan tindak lanjut: penanda "belum lengkap" pada master bila salah satu sisi kosong dan penyelarasan aturan sampel widget admin dengan `qty_check`.
