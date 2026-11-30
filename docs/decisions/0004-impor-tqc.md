# 0004 — Impor TQC dan hari produksi (F4)

Tanggal: 4 November 2026
Status: dipakai F4; poin terbuka menunggu contoh file ERP

## Keputusan

| Topik | Keputusan |
|---|---|
| Format | CSV trial (BOM UTF-8, CRLF). XLS dinormalisasi manual |
| Pemetaan | Adaptif dari nama header; bila baris pertama bukan header, pakai urutan tetap 16 kolom |
| Kolom tetap | 14 = `defect_code` (tanpa judul), 15 = qty defect, 16 = `qty_check` diabaikan untuk penyebut |
| Kolom wajib | tanggal, cell, PO, nama defect, qty. Header tanpa kolom wajib ditolak dengan pesan jelas |
| Tanggal | `Y-m-d`, `d/m/Y`, `d-m-Y`, `d Bulan Y`, serial Excel, `Ymd` |
| Jam | `H:i`, `H.i`, `HHMM`, pecahan hari, AM/PM; kosong → `00:00:00` |
| Kunci idempoten | `inspected_date` + `time_start` + `cell_id` + `purchase_order_id` + `seq` |
| Kunci defect | pemeriksaan + `type` + `defect_name` |
| Duplikat | Baris persis sama diabaikan; qty berbeda untuk kunci sama dijumlahkan |
| PO | Nol di depan dibuang untuk PO numerik; PO alfanumerik dipertahankan |
| Master baru | Cell, PO, dan model dibuat otomatis saat impor; model hanya dari kolom model di file |
| Tipe CTQ | Dipetakan ke `ctq_types` bila namanya sudah ada; bila tidak, `ctq_type_id` kosong |
| Baris gagal | Disimpan di `tqc_imports.failed_rows` (maks 100) + jumlah `rows_failed` |
| Qty 0 | Dilewati, dihitung di `rows_skipped` |
| Kalender produksi | Satu baris per tanggal + cell + model, hanya untuk tanggal yang benar-benar berproduksi; hari jeda tidak dicatat |
| Penyebut | `target_per_hour` × `hours` dari `settings` (bawaan 120 × 8 = 960), bisa beda per tanggal |
| Input admin | Isi periode + hari kerja + jam bawaan, sistem membuat daftar tanggal aktual; admin menghapus baris hari jeda dan menyesuaikan jam per tanggal. Tidak ada penyimpanan rentang buta |
| Tanggal tanpa baris | Dianggap tidak berproduksi: tidak masuk penyebut maupun tren, bukan 0 defect |
| Cell sudah punya model lain di tanggal sama | Tanggal itu dilewati dengan peringatan; admin membagi jam lewat ubah baris |
| Asal hari produksi | `file` (impor) atau `manual` (admin); baris `manual` tidak ditimpa impor |
| Pratinjau | Tidak menulis apa pun, termasuk master baru |
| Data TQC | Admin bisa mengoreksi pemeriksaan dan defect langsung di Filament; koreksi tidak menimpa file sumber |
| Cakupan | Tidak ada widget cakupan; admin melacak sendiri lewat filter model/cell |
| Detail baris kalender | Halaman view dengan ringkasan penyebut + tab hanya-baca Pemeriksaan TQC dan Defect TQC; relasi memakai tanggal + cell + model (tanpa foreign key) |
| File tersimpan | `storage/app/private/tqc-imports`, dihapus setelah impor berhasil |

## Alasan

- Pemetaan adaptif menghindari parser rapuh saat nama kolom ERP berubah; fallback urutan menjaga file lama tanpa header tetap bisa dibaca.
- `time_start` dan `seq` diberi nilai bawaan supaya kunci unik MySQL bekerja (NULL selalu dianggap berbeda).
- Pratinjau tanpa tulis mencegah master tercemar oleh file yang salah pilih.
- Hari produksi dipisah dari pemeriksaan agar penyebut tetap 960 walau cell tidak mencatat defect.

## Poin terbuka

- Contoh `.xls`/CSV asli ERP untuk memastikan arti 13 kolom pertama.
- Perilaku koreksi: qty berbeda saat unggah ulang dijumlahkan (mengikuti 0001), bukan mengganti.
- Apakah baris `manual` boleh diubah menjadi `file` saat impor berikutnya.
- Contoh file ERP belum tersedia; hari bersih (defect 0) tidak muncul di file, jadi penyebut hanya bisa dari kalender manual.
