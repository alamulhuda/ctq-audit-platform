# 0002 — Input RQC lewat Vue untuk roving, role auditor

Tanggal: 3 November 2026
Status: dikunci
Mengubah: `0001-keputusan-awal.md`
Direvisi sebagian: `0007-label-sesi-checking-time.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Role | `roving`, `admin`, `auditor` (menggantikan `pembaca`) |
| Input RQC roving | Vue + Inertia di `/rqc`, bukan Filament |
| Input RQC admin | Filament, **atas nama roving** yang dipilih |
| Akses panel Filament | Hanya `admin` |
| Akses dashboard | `admin` + `auditor` |
| Akses roving | Hanya input RQC dan riwayat miliknya |
| Model tanpa setup | Disembunyikan dari daftar model roving |
| Jejak input admin | Kolom `rqc_inspections.created_by` |
| Offline/PWA | Belum. Fase terpisah setelah input online stabil |

## Alasan

- Filament memaksa satu halaman dengan nested repeater dan round-trip Livewire
  per perubahan. Form RQC berisi N proses × M defect + foto, tidak cocok untuk
  HP di lantai produksi.
- Roving hanya butuh satu tugas; memisahkan `/rqc` dari `/admin` menghilangkan
  menu setup, PO, dan user yang tidak relevan.
- `RqcInspectionService` tetap satu-satunya tempat aturan domain, sehingga dua
  jalur input (Vue dan Filament) tidak bisa berbeda hasil.

## Aturan turunan

- Sesi unik per `(user_id, inspected_date, checking_time, cell_id, area_id)`.
  `user_id` selalu roving yang diinspeksi, termasuk saat admin yang menginput.
- `created_by` mencatat admin yang menginput. Null untuk data lama.
- Admin wajib memilih roving aktif (role `roving`, `is_active = true`).
- Roving tidak boleh menginput atas nama roving lain; service menolaknya.
- Area yang ditawarkan di form diambil dari `model_processes` aktif model itu,
  bukan seluruh tabel `areas`.
- PO yang ditawarkan hanya PO milik model tersebut.
- Roving tidak bisa edit atau hapus sesi. Koreksi lewat admin.
  **Digantikan `0007`:** roving boleh mengoreksi sesinya sendiri (checking time,
  cell, PO, dan item); hapus sesi tetap tidak ada.

## Konsekuensi

- Roving dan auditor ditolak di `/admin/login` dengan pesan ke `/login`.
- `homeRouteName()`: roving → `rqc.index`, auditor dan admin → `dashboard`.
  Panel Filament dibuka lewat menu Admin, bukan tujuan setelah login.
- Tabel `users.role` diubah lewat migration, bukan edit migration lama.
- Pemetaan user ↔ model diatur di `0006`; pemetaan user ↔ cell/area belum ada,
  jadi dropdown roving berisi semua roving aktif dan admin yang memilih.
