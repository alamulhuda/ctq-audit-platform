# Dokumentasi CTQ Audit Platform

Referensi proyek. Dokumen di folder ini adalah acuan; kode mengikuti dokumen ini.

## Isi

- [PRD](<prd/PRD Dashboard CTQ audit (RQC dan TQC).md>) — kebutuhan produk, aturan hitung, menu, rilis.
- [Skema database](<database/Skema database CTQ audit.html>) — skema tabel awal + view gabungan. Buka di browser.

## Stack Saat Ini

- **Backend:** AdonisJS v6 (TypeScript, Node.js 22+, Lucid ORM, VineJS, Shield)
- **Database:** PostgreSQL (`pg`)
- **Frontend:** Inertia 2 + Vue 3 + Vite 6 + Tailwind CSS v3 + `shadcn-vue` (panel admin `/admin`, dashboard auditor `/`, CTQ Document `/ctq-documents`, input RQC `/rqc`)
- **Visualisasi & File:** ECharts (`vue-echarts`), `@unovis/vue`, ExcelJS, `csv-parse`, `qrcode`, `archiver`
- **Testing:** Japa (`@japa/runner`)

## Catatan

- File data mentah (CSV/XLS) **tidak** disimpan di repo. Lihat `imports/.gitignore`.
- Aturan domain dan konvensi teknis terbaru dirangkum di [AGENTS.md](../AGENTS.md).
