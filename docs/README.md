# Dokumentasi CTQ Audit Platform

Referensi proyek. Dokumen di folder ini adalah acuan; kode mengikuti dokumen ini.

## Isi

- [PRD](<prd/PRD Dashboard CTQ audit (RQC dan TQC).md>) — kebutuhan produk, aturan hitung, menu, rilis.
- [Skema database](<database/Skema database CTQ audit.html>) — skema tabel awal + view gabungan. Buka di browser.
- [Keputusan awal](decisions/0001-keputusan-awal.md) — keputusan awal proyek (bagian stack digantikan oleh 0013 & 0014).
- [Input RQC Vue + role auditor](decisions/0002-vue-input-rqc-dan-role-auditor.md) — mengubah 0001.
- [Dashboard RQC](decisions/0003-dashboard-rqc.md) — filter, periode, sampel, fokus F3.
- [Impor TQC](decisions/0004-impor-tqc.md) — pemetaan CSV/XLSX, idempotensi, hari produksi F4.
- [Nonaktifkan model](decisions/0005-nonaktifkan-model.md) — model nonaktif hilang dari picker, form input, dan tab riwayat; riwayat tetap.
- [Pembagian model roving](decisions/0006-pembagian-model-roving.md) — roving hanya membuka model yang ditugaskan admin.
- [Label sesi checking time](decisions/0007-label-sesi-checking-time.md) — Pagi/Sore sebagai label sesi, bukan shift atau jam.
- [Target sesi per cell](decisions/0008-target-sesi-per-cell.md) — target 2 sesi per cell per hari; sesi ke-3 diberi peringatan.
- [Sampel RQC per proses](decisions/0009-sampel-rqc-per-proses.md) — sampel mengikuti qty check tiap proses.
- [Detail defect per defect](decisions/0010-detail-defect-per-defect.md) — action plan, foto, root cause, corrective, dan stop line disimpan per defect.
- [Sesi RQC multi-area](decisions/0011-sesi-rqc-multi-area.md) — satu sesi dapat mencakup beberapa area; unique slot tanpa area; area bebas diubah saat koreksi.
- [Artikel dan kalender TQC](decisions/0012-artikel-dan-kalender-tqc.md) — pemetaan artikel ke model dan sinkronisasi kalender TQC.
- [Admin Inertia + Vue](decisions/0013-admin-inertia-vue.md) — penggantian panel admin ke Inertia + Vue (`shadcn-vue`).
- [Migrasi AdonisJS v6 + PostgreSQL](decisions/0014-migrasi-adonisjs-postgresql.md) — migrasi backend dari Laravel/PHP/MySQL ke AdonisJS v6 (TypeScript) + PostgreSQL.
- [Desain CTQ Document](plans/2026-12-07-ctq-document-design.md) — arsitektur modul CTQ Document, role `document`, dan QR Barcode.
- [Rencana Migrasi AdonisJS + PostgreSQL](plans/2026-12-09-adonis-postgres-migration.md) — rincian tahapan migrasi dan paritas fitur.

## Stack Saat Ini

- **Backend:** AdonisJS v6 (TypeScript, Node.js 22+, Lucid ORM, VineJS, Shield)
- **Database:** PostgreSQL (`pg`)
- **Frontend:** Inertia 2 + Vue 3 + Vite 6 + Tailwind CSS v3 + `shadcn-vue` (panel admin `/admin`, dashboard auditor `/`, CTQ Document `/ctq-documents`, input RQC `/rqc`)
- **Visualisasi & File:** ECharts (`vue-echarts`), `@unovis/vue`, ExcelJS, `csv-parse`, `qrcode`, `archiver`
- **Testing:** Japa (`@japa/runner`)

## Catatan

- File data mentah (CSV/XLS) **tidak** disimpan di repo. Lihat `imports/.gitignore`.
- PRD, HTML skema, dan keputusan 0001–0013 dipertahankan sebagai catatan historis; aturan domain tetap berlaku sedangkan stack teknis mengikuti keputusan 0014.
