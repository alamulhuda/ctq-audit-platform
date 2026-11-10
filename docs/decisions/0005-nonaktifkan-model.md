# 0005 — Nonaktifkan model

Tanggal: 10 November 2026
Status: dikunci (dikonfirmasi user)

## Keputusan

| Topik | Keputusan |
|---|---|
| Kolom | `models.is_active` (boolean, default `true`) |
| Nonaktif | Model hilang dari picker model roving, form input RQC (Vue dan Filament), dan tab Riwayat RQC |
| Riwayat | Sesi lama tetap tersimpan dan tetap tampil di tab "Semua model"; admin tetap bisa mengoreksinya |
| Jalur langsung | `/rqc/input/{model}`, `/rqc/input/{model}/setup`, dan POST input ditolak 404 |
| Service | `RqcInspectionService::create` menolak model nonaktif; `update` (koreksi admin) tetap boleh |
| Hapus | Model tetap tidak dihapus; FK `restrictOnDelete` menjaga data RQC/TQC/PO |
| Master | Toggle "Aktif" di form Model, kolom status + filter di daftar Model |

## Alasan

- Model yang selesai produksi cukup disembunyikan, bukan dihapus, supaya riwayat
  RQC dan penyebut TQC tidak rusak.
- Picker, form input, dan tab riwayat hanya menampilkan model yang masih dipakai
  supaya roving tidak salah pilih.
- Tab "Semua model" menjadi jalan untuk melihat riwayat model nonaktif.

## Konsekuensi

- Menonaktifkan model tidak mengubah angka dashboard historis.
- Roving tidak bisa lagi membuka sesi baru untuk model itu, tetapi riwayat
  miliknya di `/rqc/riwayat` tetap tampil.
