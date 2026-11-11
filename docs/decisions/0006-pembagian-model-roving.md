# 0006 — Pembagian model per roving

Tanggal: 11 November 2026
Status: dikunci (dikonfirmasi user)

## Keputusan

| Topik | Keputusan |
|---|---|
| Relasi | Tabel pivot `model_user` (`user_id`, `model_id`), many-to-many |
| Pengaturan | Admin di form Pengguna, multi-select chip "Model RQC"; satu roving boleh 1, 2, atau semua model |
| Roving tanpa penugasan | Tidak bisa input model apa pun; admin wajib mencentang minimal satu |
| Daftar model | Picker `/rqc` hanya model aktif + punya setup aktif + ditugaskan ke roving itu |
| Jalur langsung | `/rqc/input/{model}`, `/setup`, dan POST ditolak 403 bila tidak ditugaskan |
| Admin input | Ikut aturan: model yang ditawarkan dan diterima hanya model milik roving terpilih |
| Koreksi admin | `update` tidak dibatasi penugasan; sesi lama tetap bisa dikoreksi walau penugasan dicabut |
| Riwayat | Tidak berubah; mencabut penugasan tidak menghapus sesi lama |
| Backfill | Migration menugaskan semua model aktif ber-setup ke roving yang sudah ada |
| Hapus | Model yang masih ditugaskan diblokir `MasterDeletion`; hapus user mencabut pivot (cascade) |
| Model nonaktif | Tetap tampil di select penugasan dengan label "(nonaktif)" agar penugasannya bisa dicabut |

## Alasan

- Pembagian kerja roving ditentukan per model, bukan per cell/area, karena satu
  roving biasanya memegang beberapa model di lini yang sama.
- Penugasan kosong sengaja berarti "belum bisa input", supaya admin sadar harus
  mengatur akses; backfill migration mencegah roving lama tiba-tiba terkunci.
- Aturan ditegakkan di `RqcInspectionService` supaya jalur Vue dan Filament tidak
  bisa berbeda, dan `abort(403)` di controller menutup akses URL langsung.

## Konsekuensi

- Roving baru tidak bisa input sampai admin memilih modelnya.
- Angka dashboard, riwayat, dan penyebut TQC tidak terpengaruh.
- Belum ada pemetaan user ↔ cell/area; pembatasan hanya di level model.
