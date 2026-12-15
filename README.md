# CTQ Audit Platform

Aplikasi web **CTQ Audit** (RQC, TQC, dan CTQ Document) untuk lini produksi sepatu — dibangun sebagai monorepo **AdonisJS v6 (TypeScript) + PostgreSQL + Inertia 2 + Vue 3**.

## Modul Utama

- **Dashboard Auditor (`/`, `/dashboard/*`)** — Dashboard RQC Inline, TQC EOL, Master 50:50, Gabungan, Defect CTQ (USP), dan halaman Immediate Action (read-only untuk `auditor`, akses penuh untuk `admin`).
- **Input RQC Mobile-First (`/rqc/*`)** — Pemilih model, wizard input RQC multi-area, upload foto defect/action plan terkompresi, dan riwayat inspeksi untuk `roving` (mendukung PWA).
- **Portal CTQ Document (`/ctq-documents/*`, `/d/*`)** — Daftar dokumen audit per model, assessment point, bukti foto/lampiran, dan QR Barcode (wajib login dengan redirect otomatis ke URL hasil scan serta pembatasan akses per model).
- **Panel Admin (`/admin/*`)** — Manajemen master setup CTQ, artikel, PO, kalender produksi TQC, impor/ekspor XLSX & CSV (RQC & TQC), manajemen CTQ Document, pengguna & peran, pengaturan dashboard, serta notifikasi in-app (`shadcn-vue`).

## Stack Teknologi

- **Backend:** Node.js 22+, TypeScript 5.8, AdonisJS v6 (`@adonisjs/core`, `@adonisjs/lucid`, `@adonisjs/auth`, `@adonisjs/session`, `@adonisjs/shield`, `@vinejs/vine`)
- **Database:** PostgreSQL (`pg`)
- **Frontend:** Inertia 2 (`@inertiajs/vue3`) + Vue 3 (`<script setup>`) + Vite 6 + Tailwind CSS v3 + `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `@unovis/vue`)
- **Visualisasi & File:** ECharts (`vue-echarts`), ExcelJS, `csv-parse`, `qrcode`, `archiver`
- **Testing & Quality:** Japa (`@japa/runner`), ESLint, Prettier, TypeScript (`tsc --noEmit`)

## Memulai (Development)

```bash
# 1. Install dependencies
npm install

# 2. Salin konfigurasi environment dan sesuaikan kredensial PostgreSQL
cp .env.example .env

# 3. Jalankan migrasi database
node ace migration:run

# 4. (Opsional) Seed data demo / akun admin awal
node ace db:seed

# 5. Jalankan server pengembangan (AdonisJS + Vite HMR)
npm run dev
```

## Perintah Penting

```bash
npm run dev              # Server pengembangan + Vite HMR
npm run build            # Build produksi (backend + aset Vite)
npm run start            # Jalankan hasil build produksi
npm run test             # Jalankan seluruh test suite (Japa)
npm run typecheck        # Cek tipe TypeScript (tsc --noEmit)
npm run lint             # Cek ESLint
npm run format           # Format kode dengan Prettier
npm run tunnel           # Demo tunnel via Cloudflare
npm run tunnel:tailscale # Demo tunnel via Tailscale Funnel
```

## Peran Pengguna (RBAC)

- **`admin`**: akses penuh ke panel `/admin`, dashboard auditor, portal CTQ Document, dan input RQC atas nama roving.
- **`document`**: mengelola CTQ Document di `/admin/ctq-documents` dan mengakses portal `/ctq-documents`.
- **`auditor`**: read-only pada dashboard dan/atau CTQ Document sesuai flag akses (`can_access_dashboard`, `can_access_documents`) dan pembatasan model (`model_user`).
- **`roving`**: khusus input & riwayat RQC di `/rqc` sesuai penugasan model (`model_user`).

## Dokumentasi

Lihat folder [docs/](docs/README.md) untuk PRD, skema database, rencana desain, dan catatan keputusan arsitektur (`docs/decisions/`), serta [AGENTS.md](AGENTS.md) untuk panduan konvensi kode dan aturan domain.
