# 0013 — Migrasi Panel Admin dari Filament ke Inertia + Vue 3 (`shadcn-vue`)

- **Status**: Disetujui & diterapkan
- **Tanggal**: 2026-12-07

## Konteks

Aplikasi sebelumnya memakai dua stack UI berbeda di satu monorepo:

- **Filament 4 (Livewire + Blade + Alpine)** untuk `/admin`
- **Inertia 2 + Vue 3 + Tailwind CSS v3** untuk Dashboard Auditor (`/`, `/dashboard/*`) dan input Roving (`/rqc/*`)

Memelihara dua stack terpisah menambah beban dependensi (35 paket Composer Filament/Livewire), membuat tampilan dan pola interaksi tidak seragam, serta membatasi kustomisasi komponen modern (seperti `DateRangePicker`, notifikasi lonceng in-app, skeleton loading, dan tabel responsif).

## Keputusan

1. **Panel Admin `/admin` dimigrasikan penuh ke Inertia 2 + Vue 3 + Tailwind CSS v3 + `shadcn-vue` (`reka-ui`, `lucide-vue-next`, `@unovis/vue`)**.
2. **Backend Laravel tetap 100% dipertahankan**: seluruh Model, Service domain (`RqcInspectionService`, `RqcImportService`, `RqcExportBuilder`, `TqcImportService`, `TqcCalendarSyncService`, `ModelSetupService`, `AuditDashboardService`, `TqcDashboardService`), Support (`MasterDeletion`, `FactoryName`, `DashboardFilters`), Activity Log, dan MySQL tetap dipakai tanpa duplikasi aturan domain.
3. **Login satu pintu di `/login`** (NIK atau email) untuk seluruh peran (`admin`, `roving`, `auditor`). Akses `/admin/login` diarahkan ke `/login`, dan seluruh route `/admin/*` dilindungi middleware `EnsureAdmin` (hanya `admin` aktif; role lain atau akun nonaktif ditolak `403`).
4. **Filament 4 dan Livewire dihapus** dari aplikasi (`app/Filament`, `AdminPanelProvider`, `resources/views/filament`, serta paket `filament/filament` dan `oriondevelops/filament-greeter`).
5. **Tailwind CSS v3 tetap dipertahankan** agar Dashboard Auditor (`/dashboard`) dan Roving (`/rqc`) tidak terdampak.

## Dampak

- Satu stack frontend seragam (Inertia 2 + Vue 3) di seluruh aplikasi: `/admin`, `/dashboard`, dan `/rqc`.
- 35 paket Composer Filament/Livewire terhapus; waktu eksekusi test suite dan konsumsi memori PHP turun signifikan.
- Seluruh fitur admin lama terjaga 100% paritasnya ditambah peningkatan UX: lonceng notifikasi input RQC real-time (database notifications + polling), skeleton loading, sorting tabel Asc/Desc, `DateRangePicker`, dan chart batang Unovis.
