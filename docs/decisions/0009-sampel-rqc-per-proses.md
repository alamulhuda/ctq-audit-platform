# 0009 — Sampel RQC 20 pcs per proses

Tanggal: 19 November 2026
Status: dikunci
Mengubah: `0007-label-sesi-checking-time.md`, `0008-target-sesi-per-cell.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Sampel per proses | 20 pcs untuk setiap proses aktif yang diperiksa |
| Sampel sesi | jumlah proses aktif pada model dan area terpilih × 20 pcs |
| Contoh | 1 area dengan 5 proses = 100 pcs untuk sesi Pagi; sesi Sore juga 100 pcs |
| Area | Area menentukan proses yang diperiksa, bukan menambah sampel |
| Proses critical/USP | Tetap dihitung sebagai proses; `is_usp` tidak menambah sampel |
| Checking time | `Pagi`/`Sore` tetap label sesi, bukan jadwal atau kunci jumlah input |
| Jumlah input | Input tetap dua kali sehari (Pagi dan Sore); tidak ada penguncian baru |
| Sesi ke-3 | Tetap mengikuti `0008`: tersimpan dan hanya diberi peringatan |
| Qty check setup | `model_processes.qty_check_default` tidak lagi menentukan sampel RQC baru |
| Snapshot | `rqc_items.qty_check` menyimpan 20 pcs per proses agar riwayat tidak berubah |
| Dashboard | Belum diubah pada iterasi ini; akan mengikuti perombakan dashboard |

## Alasan

- Setiap proses CTQ diperiksa pada 20 pcs yang sama, sehingga jumlah proses
  menentukan total pemeriksaan dalam satu sesi.
- Area hanya mengelompokkan proses. Satu sesi memeriksa proses pada area yang
  dipilih, dan area tidak menambah 20 pcs di luar proses tersebut.
- `Pagi`/`Sore` tidak perlu dikunci sebagai jadwal karena jam kerja tidak tetap.
- Menyimpan `qty_check` per item menjaga arti riwayat ketika aturan atau setup
  berubah.

## Konsekuensi

- Sampel sesi tidak lagi dihitung dari `Setting::get('rqc_sample_size')`.
- Defect per proses dibatasi 20 pcs, sehingga total defect sesi maksimal
  `jumlah proses × 20` dan defect rate sesi tidak melebihi 100%.
- Admin Filament dan Vue `/rqc` menampilkan total sampel sesi dalam pcs.
- `qty_check_default` dipertahankan untuk kompatibilitas data lama, tetapi
  input RQC baru selalu memakai 20 pcs.
- Dashboard RQC masih memakai asumsi lama sampai perombakan dashboard selesai.
