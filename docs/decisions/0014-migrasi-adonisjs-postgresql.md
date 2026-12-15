# 0014 — Migrasi Backend ke AdonisJS v6 (TypeScript) + PostgreSQL

Tanggal: 2026-12-15
Status: Diterapkan

## Konteks

Aplikasi awalnya dibangun dengan Laravel 12 (PHP 8.3) + Filament + MySQL (lihat `0001-keputusan-awal.md`), kemudian panel admin dipindahkan ke Inertia + Vue (`shadcn-vue`) pada `0013-admin-inertia-vue.md`. Untuk menyatukan seluruh codebase dalam ekosistem TypeScript/Node.js serta memanfaatkan PostgreSQL sebagai basis data utama, seluruh backend dimigrasikan ke AdonisJS v6 + PostgreSQL.

## Keputusan

1. **Backend & Runtime:** Seluruh kode PHP/Laravel/Filament dihapus dan digantikan oleh **AdonisJS v6 (TypeScript)** dengan Lucid ORM, VineJS, `@adonisjs/auth`, `@adonisjs/session`, `@adonisjs/shield`, dan `@adonisjs/inertia`.
2. **Database:** Migrasi dari MySQL ke **PostgreSQL** (`pg`).
3. **Impor/Ekspor & Utilitas:** `phpoffice/phpspreadsheet` digantikan `exceljs` + `csv-parse`; `spatie/laravel-activitylog` digantikan `ActivityLogService` native; pengujian memakai **Japa** (`@japa/runner`).
4. **Aturan Domain Tetap Sama:** Seluruh rumus pass rate/defect rate, aturan RQC/TQC, kalender produksi, pembatasan model (`model_user`, `model_cell`), dan hak akses peran tetap mengacu pada keputusan `0002`–`0012`.
5. **Keamanan QR & Storage:** Endpoint QR `/d/*` dan file `/storage/*` mewajibkan login dengan verifikasi hak akses dokumen/model, normalisasi path kanonik, serta whitelist ekstensi upload lampiran CTQ Document.

## Dampak

- Menggantikan bagian stack teknis (PHP/Laravel/Filament/MySQL) pada `0001`–`0013` tanpa mengubah aturan domain.
- Seluruh perintah pengembangan, migrasi, build, dan pengujian kini menggunakan `npm run ...` dan `node ace ...`.
