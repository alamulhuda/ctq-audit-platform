# Dokumentasi CTQ Audit Dashboard

Referensi proyek. Dokumen di folder ini adalah acuan; kode mengikuti dokumen ini.

## Isi

- [PRD](<prd/PRD Dashboard CTQ audit (RQC dan TQC).md>) — kebutuhan produk, aturan hitung, menu, rilis.
- [Skema database](<database/Skema database CTQ audit.html>) — 16 tabel + view gabungan. Buka di browser.
- [Keputusan awal](decisions/0001-keputusan-awal.md) — keputusan yang sudah dikunci sebelum implementasi.
- [Input RQC Vue + role auditor](decisions/0002-vue-input-rqc-dan-role-auditor.md) — mengubah 0001.
- [Dashboard RQC](decisions/0003-dashboard-rqc.md) — filter, periode, sampel, fokus F3.
- [Impor TQC](decisions/0004-impor-tqc.md) — pemetaan CSV, idempotensi, hari produksi F4.
- [Nonaktifkan model](decisions/0005-nonaktifkan-model.md) — model nonaktif hilang dari picker, form input, dan tab riwayat; riwayat tetap.

## Stack

- Laravel 12, PHP 8.3
- Filament 4 (admin, input RQC atas nama roving, impor TQC)
- Inertia 2 + Vue 3 (dashboard auditor + input RQC roving di `/rqc`)
- MySQL
- ECharts (dashboard), PhpSpreadsheet (impor), spatie/laravel-activitylog

## Catatan

- File data mentah (CSV/XLS) **tidak** disimpan di repo. Lihat `imports/.gitignore`.
- PRD dan HTML skema adalah salinan apa adanya dari sumber awal.
