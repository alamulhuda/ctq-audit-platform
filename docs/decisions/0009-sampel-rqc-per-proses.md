# 0009 — Sampel RQC mengikuti qty check per proses

Tanggal: 19 November 2026
Status: dikunci
Mengubah: `0007-label-sesi-checking-time.md`, `0008-target-sesi-per-cell.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Sampel per proses | mengikuti `qty_check_default` proses di setup CTQ; nilai bawaan 20 pcs |
| Sampel sesi | jumlah `qty_check` seluruh proses aktif pada model dan area terpilih |
| Contoh | 5 proses × 20 pcs = 100 pcs untuk sesi Pagi; sesi Sore juga 100 pcs |
| Area | Area menentukan proses yang diperiksa, bukan menambah sampel |
| Proses critical/USP | Tetap dihitung sebagai proses; `is_usp` tidak menambah sampel |
| Checking time | `Pagi`/`Sore` tetap label sesi, bukan jadwal atau kunci jumlah input |
| Jumlah input | Input tetap dua kali sehari (Pagi dan Sore); tidak ada penguncian baru |
| Sesi ke-3 | Tetap mengikuti `0008`: tersimpan dan hanya diberi peringatan |
| Qty check setup | `model_processes.qty_check_default` dapat diatur di setup CTQ; nilai bawaan 20 pcs |
| Snapshot | `rqc_items.qty_check` menyimpan nilai setup saat sesi dibuat agar riwayat tidak berubah; koreksi tidak boleh mengubah qty check, hanya setup CTQ yang bisa mengubahnya |
| Dashboard | Belum diubah pada iterasi ini; akan mengikuti perombakan dashboard |

## Alasan

- Setiap proses CTQ diperiksa pada qty check yang diatur admin (bawaan 20 pcs),
  sehingga jumlah proses menentukan total pemeriksaan dalam satu sesi.
- Area hanya mengelompokkan proses. Satu sesi memeriksa proses pada area yang
  dipilih, dan area tidak menambah sampel di luar proses tersebut.
- `Pagi`/`Sore` tidak perlu dikunci sebagai jadwal karena jam kerja tidak tetap.
- Menyimpan `qty_check` per item menjaga arti riwayat ketika aturan atau setup
  berubah.

## Konsekuensi

- Sampel sesi tidak lagi dihitung dari `Setting::get('rqc_sample_size')`.
- Defect per proses dibatasi sesuai qty check proses, sehingga total defect sesi
  maksimal sebesar total sampel sesi dan defect rate sesi tidak melebihi 100%.
- Admin Filament dan Vue `/rqc` menampilkan total sampel sesi dalam pcs.
- `qty_check_default` tetap menjadi nilai sampel per proses; admin dapat
  mengubahnya di setup CTQ. Nilai bawaan form dan database adalah 20 pcs.
- Halaman koreksi RQC Filament menampilkan proses per area dan memungkinkan
  admin mengubah qty defect, mengganti proses, menambah proses, dan menghapus
  proses. Qty check tetap terkunci pada snapshot sesi; nilai baru hanya diambil
  dari setup saat proses ditambah/diganti.
- Dashboard RQC masih memakai asumsi lama sampai perombakan dashboard selesai.
