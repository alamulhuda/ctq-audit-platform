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
- [Pembagian model roving](decisions/0006-pembagian-model-roving.md) — roving hanya membuka model yang ditugaskan admin.
- [Label sesi checking time](decisions/0007-label-sesi-checking-time.md) — Pagi/Sore sebagai label sesi, bukan shift atau jam.
- [Target sesi per cell](decisions/0008-target-sesi-per-cell.md) — target 2 sesi per cell per hari; sesi ke-3 diberi peringatan.
- [Sampel RQC per proses](decisions/0009-sampel-rqc-per-proses.md) — sampel mengikuti qty check tiap proses.
- [Detail defect per defect](decisions/0010-detail-defect-per-defect.md) — action plan, foto, root cause, corrective, dan stop line disimpan per defect.
- [Sesi RQC multi-area](decisions/0011-sesi-rqc-multi-area.md) — satu sesi dapat mencakup beberapa area; unique slot tanpa area; area bebas diubah saat koreksi.

## Stack

- Laravel 12, PHP 8.3
- Filament 4 (admin, input RQC atas nama roving, impor TQC)
- Inertia 2 + Vue 3 (dashboard auditor + input RQC roving di `/rqc`)
- MySQL
- ECharts (dashboard), PhpSpreadsheet (impor), spatie/laravel-activitylog

## Catatan

- File data mentah (CSV/XLS) **tidak** disimpan di repo. Lihat `imports/.gitignore`.
- PRD dan HTML skema adalah salinan apa adanya dari sumber awal.
