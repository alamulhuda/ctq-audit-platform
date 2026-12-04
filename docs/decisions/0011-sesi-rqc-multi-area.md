# 0011 — Sesi RQC multi-area

Tanggal: 27 November 2026
Status: dikunci
Mengubah: bagian area pada `0007-label-sesi-checking-time.md`, `0008-target-sesi-per-cell.md`, dan `0009-sampel-rqc-per-proses.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Area per sesi | Satu sesi dapat memilih **beberapa area** (multi-select manual) |
| Penentuan area aktif | Manual oleh roving; belum ada kalender produksi area per tanggal |
| Keunikan sesi | Satu sesi per **roving + tanggal + checking time + cell**, tanpa area pada kunci unik |
| Handover | Roving lain tetap boleh memiliki sesi sendiri di slot yang sama |
| Proses | Seluruh proses aktif dari area yang dipilih; satu item per proses |
| Sampel sesi | Jumlah `qty_check_default` seluruh proses dari area yang dipilih |
| Target | Tetap 2 sesi per cell per hari; sesi ke-3 dan seterusnya diberi peringatan |
| Koreksi area | Area bebas ditambah atau dihapus. Menghapus area menghapus item dan defect area itu; minimal satu area harus tersisa; perubahan dicatat di activity log |
| Riwayat/ekspor | Menampilkan daftar area sesi |
| Dashboard | Area bukan dimensi defect rate; panel proses tetap dikelompokkan per area setup |
| Dashboard | Jumlah checking time per area dihitung di RQC Inline dari pivot area sesi (F5) |
| Data lama | `rqc_inspections.area_id` menjadi legacy nullable; backfill ke pivot `rqc_inspection_areas`; unique slot baru |
| Duplikat slot lama | Mis. beberapa sesi berbeda area di slot yang sama harus diaudit/diputuskan sebelum unique baru |

## Skema

- Tabel baru `rqc_inspection_areas` (`rqc_inspection_id`, `area_id`, timestamps, unique pasangan).
- Backfill satu baris pivot dari `rqc_inspections.area_id` lama.
- Unique sesi baru: `(user_id, inspected_date, checking_time, cell_id)`.
- Kolom `rqc_inspections.area_id` dipertahankan sementara sebagai legacy, tidak dibaca/ditulis aplikasi, lalu dapat dihapus pada migration lanjutan setelah verifikasi.
- `RqcInspection::areas()` menjadi sumber daftar area sesi.

## Alasan

- Area dapat berjalan pada tanggal berbeda (mis. sewing lebih awal, assembly menyusul). Sesi satu-area membuat 2 sesi per cell tidak menjamin semua area tercakup.
- Multi-area manual memungkinkan roving memilih hanya area yang sedang berjalan, tanpa memaksa memeriksa area yang belum aktif.
- Sampel dan snapshot proses tetap dihitung dari proses nyata yang diperiksa.
- Area tetap bukan dimensi defect rate agar perbandingan berbasis sampel tidak menyesatkan.

## Konsekuensi

- Satu sesi bisa memiliki sampel lebih besar karena mencakup beberapa area.
- Menambah area saat koreksi menambah item proses baru dengan qty 0 dan snapshot setup saat itu.
- Menghapus area saat koreksi menghapus item/defect area tersebut; file foto lama tidak otomatis dihapus dari disk.
- Dashboard Vue memakai jumlah `qty_check` per item; widget admin masih memakai aturan sampel lama (tindak lanjut). Angka checking time per area tersedia di RQC Inline.
- Laporan cakupan area (area mana yang belum diperiksa) belum dibuat; pemilihan area masih manual.
