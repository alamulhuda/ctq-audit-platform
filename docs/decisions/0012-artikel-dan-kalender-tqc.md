# 0012 — Master artikel, pemetaan TQC, dan kalender manual

Tanggal: 2 Desember 2026
Status: dikunci

## Keputusan

| Topik | Keputusan |
|---|---|
| Master artikel | Tabel `articles` dengan `code` unik dan `name` opsional |
| Relasi model | Satu model boleh punya **banyak artikel**; satu artikel hanya menempel ke **satu model** |
| Setup admin | Artikel dipilih lewat multi-select di form Model (bisa buat artikel baru langsung) dan bisa dipetakan/dipindah dari menu Master → Artikel |
| PO | `purchase_orders.article_id` opsional; kolom `article` lama disimpan sebagai mirror kode artikel |
| TQC | `tqc_inspections.article_id` menyimpan artikel per baris; kunci unik pemeriksaan ikut memakai artikel |
| Pencocokan model | Impor TQC memakai artikel → model. Nama model pada file TQC hanya info family/fallback, bukan penentu dashboard |
| Artikel belum dipetakan | Data TQC tetap diimpor dan artikel tetap dibuat, tetapi belum dihitung di dashboard mana pun |
| Kalender TQC | Impor TQC **tidak** membuat/mengubah `tqc_daily_checks` |
| Sinkronisasi kalender | Manual lewat tombol **Sinkronkan kalender TQC**; hanya artikel yang sudah dipetakan yang dihitung |
| Dashboard Vue | Tetap per model, tanpa filter artikel. Semua artikel milik model ikut ditampilkan |
| Dua artikel satu model | Defect TQC kedua artikel dijumlahkan; penyebut tetap satu baris 960 per cell per model per hari |
| Backfill | Artikel dibuat dari `purchase_orders.article` lama dan dipetakan ke model PO; admin dapat memetakan ulang |

## Skema

- `articles`: `id`, `code` unik, `name` nullable, `is_active`, timestamps.
- `article_model`: `article_id` unik, `model_id`, timestamps. Satu artikel satu model.
- `purchase_orders.article_id`: nullable, restrict on delete.
- `tqc_inspections.article_id`: nullable, restrict on delete.
- Unique pemeriksaan TQC: `(inspected_date, time_start, cell_id, purchase_order_id, article_id, seq)`.
- `tqc_daily_checks` tidak berubah; baris `origin = manual` tidak pernah ditimpa sinkronisasi.

## Alur impor TQC

1. Baca kode artikel dari file.
2. Cari/buat master artikel.
3. Cari model dari `article_model`.
4. Jika artikel sudah dipetakan, model dari artikel dipakai walaupun kolom Model di file berbeda.
5. Jika artikel belum dipetakan, data tetap disimpan; model PO baru memakai model dari file sebagai fallback dan dibuat nonaktif bila model itu belum ada.
6. Impor tidak menyentuh kalender.
7. Admin memetakan artikel ke model, lalu menekan **Sinkronkan kalender TQC**.

## Alur sinkronisasi kalender

- Target = kombinasi unik tanggal + cell + model dari pemeriksaan yang artikelnya sudah dipetakan.
- Baris `origin = file` dibuat/diperbarui; baris yang tidak lagi punya data dihapus.
- Baris `origin = manual` dipertahankan.
- Sinkronisasi idempotent dan boleh dijalankan berulang.
- Artikel yang belum dipetakan dilewati dan ditampilkan sebagai peringatan di halaman kalender/impor.

## Alasan

- Nama model di file TQC dapat berupa nama family (mis. “Taekwondo Mei Ballet”), sedangkan model RQC adalah varian spesifik (Full Grain, Long Chang). Kode artikel adalah kunci yang benar-benar membedakan varian.
- Menyimpan artikel per baris TQC membuat riwayat tetap benar walau PO dibuat di bawah model family.
- Memisahkan impor dan sinkronisasi kalender memberi kesempatan admin membuat model dan memetakan artikel lebih dulu, tanpa kalender yang salah.
- Dashboard Vue tetap sederhana: auditor memilih model, bukan dimensi artikel.

## Konsekuensi

- Artikel yang belum dipetakan tidak menambah angka TQC sampai admin memetakan dan menyinkronkan.
- Setelah memetakan/memindahkan artikel, kalender perlu disinkronkan ulang agar penyebut pindah ke model yang benar.
- Jika satu cell dalam satu hari memproduksi dua model berbeda, keduanya dapat memiliki baris 960 sendiri. Aturan pembagian penyebut untuk kasus ini belum diputuskan.
- RQC tetap memakai model sesi; artikel hanya atribut PO dan tidak memfilter dashboard RQC.
