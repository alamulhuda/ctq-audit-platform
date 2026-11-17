# 0008 — Target sesi per cell dan laporan tanpa area

Tanggal: 17 November 2026
Status: dikunci
Mengubah sebagian: `0003-dashboard-rqc.md`, `0007-label-sesi-checking-time.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Target harian | 2 sesi × 20 pcs = 40 pcs per cell per hari |
| Area | Area hanya lokasi sesi; area tidak menambah target dan bukan dimensi laporan |
| Kombinasi area | Boleh sewing–sewing, assembly–assembly, atau sewing–assembly |
| Roving per cell | Satu roving per cell; pergantian/handover roving diperbolehkan |
| Sesi ke-3 | Tetap disimpan, tetapi muncul peringatan bahwa target harian sudah terlampaui |
| Sampel | Jumlah sesi × 20; sesi ke-3 menambah sampel menjadi 60 pcs |
| Laporan area | Dihapus dari dashboard: statistik area, filter area, grafik defect rate per area, dan KPI area pada panel proses |
| Panel proses | Tetap dikelompokkan menurut area setup agar nama proses yang sama bisa dibedakan, tanpa metrik per area |
| Area di data | Tetap disimpan di sesi, form input, setup proses, dan halaman detail/admin sebagai konteks |
| Skema | Tidak ada perubahan tabel; hanya pembersihan widget `area_chart` di `dashboard_settings` |

## Alasan

- Target 40 pcs adalah target cell, bukan target tiap area. Menghitung per area
  membuat cell dengan dua area terlihat belum lengkap padahal sudah 2 sesi.
- Roving bebas memilih area per sesi, sehingga pagi di sewing dan sore di
  assembly tetap dihitung 2 sesi (40 pcs).
- Laporan per area membingungkan ketika sesi bergantian area: satu area bisa
  hanya punya 20 sampel sementara cell sudah 40 sampel.

## Konsekuensi

- `TodayCellStatus` memakai ambang 2 sesi per cell, bukan `jumlah area × 2`.
- Sesi ke-3 tidak diblokir; pengguna mendapat peringatan setelah menyimpan.
- Widget `area_chart` dihapus dari pengaturan dashboard yang sudah tersimpan.
- Ekspor dan tabel admin RQC tetap menampilkan area sebagai atribut data, bukan
  sebagai laporan.
