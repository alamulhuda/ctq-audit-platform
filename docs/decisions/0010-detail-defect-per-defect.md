# 0010 — Detail defect disimpan per defect

Tanggal: 27 November 2026
Status: dikunci
Mengubah: `0009-sampel-rqc-per-proses.md` (teknis)

## Keputusan

| Topik | Keputusan |
|---|---|
| Penyimpanan detail | Foto defect, action plan, foto action plan, root cause, corrective, dan stop line disimpan di `rqc_item_defects` |
| Wajib isi | `action_plan` dan `root_cause` wajib bila qty defect > 0; semua foto opsional |
| Input | Vue `/rqc` (input dan koreksi) serta Filament memakai field per defect |
| Data lama | Backfill nilai item-level ke setiap defect dengan qty > 0; kolom item-level disimpan sebagai legacy mirror |
| Dashboard | Findings dashboard membaca `rqc_item_defects` dengan fallback ke mirror item-level legacy (F5) |
| Riwayat dan ekspor | Detail sesi, form koreksi, infolist admin, dan CSV membaca field per defect |
| Foto | Setiap defect dapat memiliki foto defect dan foto action plan sendiri; koreksi dapat menghapus foto lewat flag `photo_removed`/`photo_action_plan_removed` |
| Qty 0 | Tidak membuat baris `rqc_item_defects`, sehingga detailnya tidak disimpan |

## Alasan

- Satu defect dapat memiliki akar masalah, tindakan perbaikan, dan bukti foto yang berbeda.
- Snapshot item-level tidak lagi menjadi sumber utama; nilainya dipertahankan sebagai fallback untuk data lama (dashboard membaca per defect).
- Backfill menjaga agar riwayat lama tetap terlihat pada tampilan per defect tanpa mengubah data mentah.

## Konsekuensi

- Pemeriksaan dan koreksi memvalidasi action plan serta root cause per defect, bukan per proses.
- Sesi lama dengan qty defect > 0 tetap dapat dibaca; defect lama tanpa detail akan meminta kelengkapan saat dikoreksi.
- Kolom detail item-level dapat dihapus setelah dashboard memakai data per defect.
- Dashboard findings sementara menampilkan detail defect pertama melalui mirror item-level.
