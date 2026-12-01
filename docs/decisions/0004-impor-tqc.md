# 0004 — Impor TQC dan hari produksi (F4)

Tanggal: 4 November 2026
Status: dipakai F4; layout export ERP Defect Analysis sudah diverifikasi

## Keputusan

| Topik | Keputusan |
|---|---|
| Format | CSV (BOM UTF-8, CRLF) atau XLSX; XLSX dibaca dari sheet aktif dan file `.xls` berlabel CSV/HTML memakai fallback CSV. Export ERP Defect Analysis 12 kolom (`Date`, `Time`, `Building`, `Cell`, `Model`, `Article`, `PO`, `Seq`, `Destination`, `Category`, `Defect Name`, `Defect`) didukung |
| Pemetaan | Adaptif dari nama header; bila baris pertama bukan header, pakai urutan tetap 16 kolom. Pratinjau menampilkan tabel header → field |
| Kolom tetap | 14 = `defect_code` (tanpa judul), 15 = qty defect, 16 = `qty_check` diabaikan untuk penyebut |
| Kolom qty defect | `Defect` (bukan `Qty` order). Bila `Qty` dan `Defect` sama-sama ada, `Qty` diabaikan seperti `qty_check` |
| Kolom wajib | tanggal, cell, PO, nama defect, qty. Header tanpa kolom wajib ditolak dengan pesan jelas |
| Tanggal | `Y-m-d`, `d/m/Y`, `d-m-Y`, `d Bulan Y`, serial Excel, `Ymd` |
| Jam | `H:i`, `H.i`, `HHMM`, pecahan hari, AM/PM; kosong → `00:00:00`; kode shift seperti `A007` disimpan apa adanya di `time_start` |
| Kunci idempoten | `inspected_date` + `time_start` + `cell_id` + `purchase_order_id` + `seq` |
| Kunci defect | pemeriksaan + nama defect (TQC tidak memakai tipe/CTQ type) |
| Duplikat | Baris persis sama diabaikan; qty berbeda untuk kunci sama dijumlahkan |
| PO | Nol di depan dibuang untuk PO numerik; PO alfanumerik dipertahankan |
| Master baru | Cell, PO, dan model dibuat otomatis saat impor; model hanya dari kolom model di file |
| Tipe CTQ | TQC tidak punya dimensi tipe/CTQ type; kolom `Type` pada file lama diabaikan dan tidak disimpan |
| Baris gagal | Disimpan di `tqc_imports.failed_rows` (maks 100) + jumlah `rows_failed` |
| Qty 0 | Dilewati, dihitung di `rows_skipped` |
| Kalender produksi | Satu baris per tanggal + cell + model, hanya untuk tanggal yang benar-benar berproduksi; hari jeda tidak dicatat |
| Penyebut | `target_per_hour` × `hours` dari `settings` (bawaan 120 × 8 = 960), bisa beda per tanggal |
| Input admin | Kalender **tidak bisa ditambah manual**: baris hanya dibuat otomatis oleh impor untuk tanggal yang punya baris defect. Admin mengoreksi target/jam kerja lewat edit dan menghapus baris yang bukan hari produksi. Tidak ada tombol tambah hari/periode |
| Input manual defect | Tombol **Tambah defect** di Data TQC: tanggal, kode jam, cell, PO, seq, kategori, nama/kode defect, qty. Pemeriksaan dibuat otomatis bila kunci tanggal + jam + cell + PO + seq belum ada (`tqc_import_id` null); defect baru ditandai `origin = manual`. Bila nama defect sudah ada di pemeriksaan yang sama, qty dijumlahkan |
| Tanggal tanpa baris | Dianggap tidak berproduksi: tidak masuk penyebut maupun tren, bukan 0 defect |
| Cell sudah punya model lain di tanggal sama | Tanggal itu dilewati dengan peringatan; admin membagi jam lewat ubah baris |
| Asal hari produksi | `file` (impor). Pembuatan manual sudah dihapus, jadi tidak ada hari produksi tanpa defect |
| Pratinjau | Tidak menulis apa pun, termasuk master baru; menampilkan pemetaan kolom yang dipakai |
| Data TQC | Satu halaman datar di `/admin/tqc-inspections`: **satu baris = satu defect**. Kolom mengikuti export ERP (tanggal, jam, building, cell, model, article, PO, seq, destination, kategori, nama defect, kode, qty) dan bisa difilter tanggal/cell/model/kategori. Tidak ada halaman detail pemeriksaan |
| Asal defect | `tqc_defects.origin` = `import` atau `manual`, ditampilkan sebagai badge **Asal** di tab Defect TQC pada halaman detail kalender produksi (bukan di daftar Data TQC) |
| Koreksi Data TQC | Aksi **Tambah defect** (input manual: header pemeriksaan + defect, `origin = manual`), **Ubah defect** (nama, kode, qty), dan **Header** (tanggal, kode jam, cell, PO, seq, kategori dengan cek duplikat kunci) langsung dari daftar; semuanya tercatat di activity log dan tidak menimpa file sumber |
| Jam aktual | DB menyimpan kode ERP apa adanya (`A007`) sebagai bagian kunci idempoten, tetapi tabel Data TQC menampilkannya sebagai jam aktual (`07:00`) |
| Cakupan | Tidak ada widget cakupan; admin melacak sendiri lewat filter model/cell |
| Hapus unggahan | Riwayat Unggah TQC bisa dihapus admin (satuan atau massal). Pemeriksaan + defect unggahan ikut terhapus lewat cascade, dan baris `tqc_daily_checks` ber-`origin = file` untuk tanggal + cell + model unggahan itu ikut dihapus **hanya bila** tidak ada pemeriksaan lain yang masih memakai kombinasi tersebut. Baris `manual` tidak pernah dihapus |
| Detail baris kalender | Halaman view dengan ringkasan penyebut + tab hanya-baca Pemeriksaan TQC dan Defect TQC; relasi memakai tanggal + cell + model (tanpa foreign key) |
| File tersimpan | `storage/app/private/tqc-imports`, dihapus setelah impor berhasil |

## Alasan

- Pemetaan adaptif menghindari parser rapuh saat nama kolom ERP berubah; fallback urutan menjaga file lama tanpa header tetap bisa dibaca.
- `time_start` dan `seq` diberi nilai bawaan supaya kunci unik MySQL bekerja (NULL selalu dianggap berbeda).
- Pratinjau tanpa tulis mencegah master tercemar oleh file yang salah pilih.
- Hari produksi dipisah dari pemeriksaan agar penyebut tetap 960 walau cell tidak mencatat defect.

## Poin terbuka

- Export ERP Defect Analysis sudah diverifikasi: `Time` berisi kode shift (mis. `A007`), `Qty` adalah qty order (diabaikan), dan `Defect` adalah qty defect.
- Perilaku koreksi: qty berbeda saat unggah ulang dijumlahkan (mengikuti 0001), bukan mengganti.
- Apakah baris `manual` boleh diubah menjadi `file` saat impor berikutnya.
- Hari bersih (defect 0) tidak muncul di file, jadi penyebut hari bersih tetap dari kalender manual.
