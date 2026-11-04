# 0003 — Dashboard RQC (F3)

Tanggal: 3 November 2026
Status: dipakai F3; poin terbuka menunggu konfirmasi

## Keputusan

| Topik | Keputusan |
|---|---|
| Rute | `/dashboard` ringkasan, `/dashboard/rqc` detail RQC |
| Sisi TQC/master | Placeholder "belum tersedia" sampai F4/F5 |
| Filter | Tanggal, tampilan, model, cell, area, PO; disimpan di URL |
| Fokus | `process_id`/`defect_id` hanya mempersempit top defect dan temuan |
| Rentang bawaan | `dashboard_settings.default_range_days` (bawaan 30 hari) |
| Mode otomatis | ≤31 hari harian, ≤120 hari mingguan, selebihnya bulanan |
| Ambang | Harian 20%, mingguan 5%; bulanan memakai ambang mingguan (sementara) |
| Sampel | Jumlah sesi × `rqc_sample_size` (20), bukan dari `qty_check` |
| Defect | Dijumlahkan dulu per bucket, baru dibagi sampel |
| Minggu | Senin–Jumat dari `week_days`; Sabtu/Minggu diabaikan **hanya** saat mode mingguan |
| Detail RQC | Panel proses dari setup aktif model; proses tanpa defect tetap tampil |
| Model detail | Model terpilih, lalu model dengan data terbaru, lalu model pertama dengan setup |
| Setup dashboard | Terpisah dari setup input RQC: tabel `dashboard_settings` (satu baris global), halaman `/admin/dashboard-settings`, khusus admin |
| Setup input RQC | Tetap di tabel `settings` (hanya parameter domain: bobot master, sampel, jam TQC) |
| Fleksibilitas tampilan | Widget tampil/sembunyi + urutan per halaman (`summary_widgets`, `rqc_widgets`); tanpa widget builder |
| Daftar dan temuan | Batas `top_defect_limit` (10) dan `findings_limit` (20) diatur di dashboard settings |
| Skema | Tabel baru `dashboard_settings`; parameter dashboard dipindah dari `settings` |

## Alasan

- Sampel dihitung dari sesi supaya hari tanpa defect tetap punya penyebut dan
  persentase tidak dirata-ratakan.
- `process_id`/`defect_id` tidak mengubah penyebut pass rate karena memfilter
  sesi berdasarkan defect akan bias (hanya sesi berdefect yang dihitung).
- Panel proses memakai setup aktif agar model baru otomatis punya dashboard,
  sesuai tujuan PRD (tidak ada dashboard per model).
- Filter di URL membuat tautan bisa dibagikan dan tombol back browser bekerja.

## Poin terbuka

- Ambang bulanan resmi (sekarang memakai 5%).
- Batas mode otomatis (31/120 hari) masih usulan.
- Penanganan Sabtu pada tampilan bulanan.
- Apakah klik defect seharusnya memfilter seluruh panel, bukan hanya temuan.
- Nama/folder halaman TQC saat F4 (`/dashboard/tqc` direncanakan).
