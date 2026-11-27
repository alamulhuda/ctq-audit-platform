# PRD: Dashboard CTQ audit (RQC dan TQC)

Draf v0.1, 30 Oktober 2026. Status: draf awal. Aturan bisnis rinci akan dilengkapi setelah penggunaan didalami.

## 1. Ringkasan

Dashboard CTQ audit untuk lini produksi sepatu yang menggabungkan dua jenis pengecekan: RQC (pengecekan proses oleh roving) dan TQC (pengecekan produk keluar oleh QC). Sistem dibangun ulang dari Looker Studio dengan Laravel, Filament, Vue, dan Inertia. Filament dipakai untuk admin (setup dan input RQC atas nama roving), sedangkan Vue dipakai untuk dashboard auditor dan form input RQC roving di HP.

## 2. Latar belakang dan masalah

- Input RQC lewat AppSheet masuk ke Google Sheet, dipicu Apps Script, lalu tampil di Looker Studio. Rantai ini ribet, mudah gagal, dan menyisakan sheet turunan (topdefect) yang dibuat dan difilter manual.
- Setiap model punya dashboard dan sheet sendiri. Model baru berarti merakit dashboard baru dari nol di Data Studio.
- Pass rate gabungan di Looker memakai blend data dan rata-rata persentase per baris (AVG), yang tidak memperhitungkan perbedaan jumlah sampel RQC dan TQC.
- Proses dan defect per model terus bertambah dan harus diikuti secara manual.
- TQC datang dari ERP sebagai ekspor .xls dan hanya tercatat saat ada defect.

## 3. Tujuan dan bukan tujuan

Tujuan:

1. Input RQC roving lewat Vue (mobile-first) dan admin lewat Filament, tanpa AppSheet, Google Sheet, dan Apps Script.
2. Setup CTQ (model, area, proses, defect) di Filament. Form input dan dashboard dibangun dari setup ini, sehingga model baru tidak butuh dashboard baru.
3. Satu dashboard untuk semua model, dengan filter fleksibel dan filter silang.
4. Pass rate dan defect rate yang dihitung dengan benar dan bisa dijelaskan.
5. Data TQC tetap dari ekspor ERP dan masuk lewat unggahan file.

Bukan tujuan (tahap ini):

- Mengganti ERP atau memindahkan input TQC dari ERP.
- Integrasi otomatis ke ERP.
- Analisis kinerja per orang dan notifikasi otomatis.
- Aplikasi mobile native dan mode offline (lihat bagian risiko).

## 4. Pengguna dan peran

- Roving: pemeriksa RQC. Menginput pengecekan (pagi dan sore) dan melihat riwayat inputnya sendiri.
- Admin: mengelola master, setup CTQ, unggahan TQC, hari produksi, pengaturan, dan pengguna.
- Auditor CTQ (pengguna utama dashboard): memantau pass rate dan menelusuri defect.
- Manajemen atau atasan: membaca ringkasan (asumsi, perlu dikonfirmasi).
- QC (TQC): menginput di ERP. Bukan pengguna sistem ini.

## 5. Cerita pengguna

Roving:

- Saya memilih model dan area, lalu form menampilkan proses dan kolom defect yang sesuai, sehingga saya hanya mengisi jumlahnya.
- Saya melampirkan foto defect dan foto action plan, serta mengisi root cause dan corrective.
- Saya melihat riwayat input saya sendiri.

Admin:

- Saya menyetup model baru dengan menyalin setup model lain lalu menyesuaikannya.
- Saya menambah proses atau defect baru tanpa menghapus yang lama.
- Saya mengunggah file TQC dan melihat hasil impornya.
- Saya mengatur jam kerja hari produksi (misalnya lembur) dan parameter dashboard.
- Saya memeriksa dan mengoreksi data RQC per model.

Auditor:

- Saya memilih rentang tanggal bebas, termasuk per bulan (1 sampai 12), lalu melihat pass rate harian, mingguan, atau bulanan per model dan cell.
- Saya mengarahkan kursor ke chart untuk melihat persentase defect, dan mengklik batang chart agar panel lain ikut menyempit.
- Saya membandingkan RQC dan TQC untuk model dan cell yang sama.
- Saya melihat proses dan defect yang paling bermasalah.

## 6. Kebutuhan fungsional

Setup dan master (Filament):

- FR-01 Master: model, area, cell, tipe CTQ, PO (nomor PO, PWI no, model, art, qty order, destination), serta pengguna dan peran.
- FR-02 Setup CTQ per model: area, lalu proses (tipe CTQ, qty check per proses dengan bawaan 20 pcs dan dapat diatur, tanda USP bila proses itu unique selling point, urutan, aktif), lalu daftar defect per proses (urutan, aktif).
- FR-03 Proses dan defect dinonaktifkan, bukan dihapus. Nama proses unik per model dan area.
- FR-04 Tombol salin setup dari model lain.
- FR-05 Urutan proses dan defect diatur dengan drag and drop.
- FR-06 Perubahan setup tercatat di log aktivitas.

Input RQC (Vue `/rqc` untuk roving, Filament untuk admin):

- FR-06a Roving memilih model lebih dulu. Hanya model dengan setup CTQ aktif yang tampil. Area yang ditawarkan diambil dari setup model itu.
- FR-07 Header sesi: roving (pengguna yang login; admin memilih roving), tanggal, pagi atau sore, cell, PO (model, art, dan qty order terisi dari PO), dan satu atau beberapa area yang sedang berjalan.
- FR-08 Bagian per proses dibangun dari setup model dan area yang dipilih: tipe CTQ, qty check, jumlah per defect, foto defect, action plan, foto action plan, durasi stop line, root cause, dan corrective.
- FR-09 Hitungan otomatis: qty defect, defect rate per proses, dan total defect rate sesi.
- FR-10 Validasi (usulan): jumlah defect tidak melebihi qty check, dan sesi yang sama (roving, tanggal, pagi atau sore, cell) tidak bisa diinput dua kali; area tidak lagi menjadi pembeda sesi.
- FR-11 Roving hanya melihat inputnya sendiri. Aturan edit dan hapus ditentukan kemudian.
- FR-12 Hasil input menyimpan salinan tipe CTQ dan merujuk ke setup, sehingga perubahan setup tidak mengubah arti riwayat.

Data RQC dan TQC (Filament):

- FR-13 Data RQC: daftar hasil input semua roving dengan tab per model dan filter area, cell, tanggal, dan roving. Halaman detail menampilkan proses, defect, dan foto. Admin dapat mengoreksi dan mengekspor.
- FR-14 Unggah TQC: unggah file .xls dari ERP. Sistem membaca tanggal bernama bulan Indonesia dan slot jam, membuat PO baru bila belum ada, dan melakukan upsert dengan kunci gabungan sehingga unggah ulang tidak menggandakan data. Riwayat unggahan tercatat.
- FR-15 Data TQC: hasil impor, hanya-baca.
- FR-16 Hari produksi TQC: penyebut harian (120 per jam dikali jam kerja, bawaan 8 jam sama dengan 960). Hari tanpa defect tetap terhitung. Barisnya dibuat dari file atau lewat aksi admin (cell, model, rentang tanggal, jam kerja), asalnya tercatat (file atau manual), dan baris manual tidak ditimpa impor.
- FR-17 Pengaturan dashboard sebagai parameter: batas defect harian dan mingguan (dashboard lama memakai 20 persen dan 5 persen), rentang bawaan, definisi minggu, dan bobot angka master.

Dashboard (Vue dan Inertia):

- FR-18 Filter bersama: rentang tanggal (bebas, pintasan, dan pilihan bulan 1 sampai 12), tampilan harian, mingguan, atau bulanan yang menyesuaikan panjang rentang secara otomatis (bisa diganti manual), cell, model, dan PO. Filter tersimpan di URL.
- FR-19 Ringkasan: gauge pass rate master, RQC, dan TQC, serta line chart dua seri dengan garis batas. Tooltip menampilkan persentase dan angka mentah.
- FR-20 Halaman RQC: panel per area dan proses yang dibangun dari setup model terpilih, top defect, dan detail temuan (root cause, action plan, stop line).
- FR-21 Halaman TQC: defect per kategori, tipe, dan nama defect, top defect, jumlah defect per jam, serta destination dan PO.
- FR-22 Filter silang: klik pada chart menerapkan filter. Filter bersama berlaku ke RQC dan TQC, sedangkan filter khusus sumber hanya ke sisinya sendiri.
- FR-23 Tata letak: sisi RQC dan TQC berdampingan (kiri RQC, kanan TQC) di ringkasan, dengan halaman RQC dan TQC terpisah.
- FR-24 Berpindah model mengganti isi panel. Tidak ada dashboard per model.

## 7. Aturan perhitungan

- Pass rate = 1 dikurangi (jumlah defect dibagi jumlah sampel). Persentase tidak dirata-ratakan.
- RQC: sampel per proses mengikuti qty check setup CTQ (bawaan 20 pcs); sampel sesi = jumlah qty check seluruh proses aktif dari area yang dipilih (bisa lebih dari satu area). Contoh 5 proses × 20 pcs = 100 pcs untuk sesi Pagi dan 100 pcs untuk sesi Sore. Area hanya lokasi sesi dan bukan dimensi laporan; area tidak menambah sampel.
- TQC: 120 pcs per jam kali 8 jam sama dengan 960 per hari, sebagai penyebut harian.
- Pass rate master = rata-rata pass rate RQC dan pass rate TQC (bobot 50:50, perlu dikonfirmasi). Bila satu sisi tidak punya data, hasilnya ditandai belum lengkap.
- Angka mingguan dan bulanan dihitung dari jumlah defect dan jumlah sampel pada periode itu, bukan dari rata-rata angka harian.
- Pada awal peluncuran, angka dibandingkan dengan Looker (yang memakai rata-rata persentase) untuk menjelaskan selisihnya.

## 8. Menu Filament

- Input: Input RQC, Riwayat input saya.
- Data: Data RQC (tab per model), Unggah TQC, Data TQC.
- Setup: Setup CTQ, Master (model, area, cell, tipe CTQ, PO), Hari produksi TQC, Pengaturan dashboard.
- Akses: Pengguna dan peran, Log aktivitas.
- Opsional: halaman awal berisi status input hari ini per cell dan area.

## 9. Arsitektur dan model data

Alur: roving memilih model lalu mengisi wizard di `/rqc` (admin dapat mengisi lewat Filament atas nama roving) dan data masuk ke database. File .xls dari ERP diunggah lewat Filament. Dashboard membaca hasil agregasi dari database lewat controller Inertia dan menampilkannya dengan Vue.

Teknologi: Laravel, Filament, Inertia.js, Vue.js, ECharts (vue-echarts), MySQL atau PostgreSQL, dan Docker.

Tabel (sekitar 16):

- Master dan setup: users, models, areas, cells, ctq\_types, purchase\_orders, model\_processes, process\_defects, settings.
- RQC: rqc\_inspections, rqc\_items, rqc\_item\_defects.
- TQC: tqc\_imports, tqc\_inspections, tqc\_defects, tqc\_daily\_checks.

Catatan desain: data PO disimpan sekali di purchase\_orders. Agregasi harian memakai view atau query bersama, dan dua sisi digabung di level periode. Tambahkan indeks pada tanggal, cell, dan model. Detail kolom ada di halaman skema database.

## 10. Kebutuhan non-fungsional (usulan)

- Performa: dashboard dengan data satu tahun tetap terasa responsif. Bila lambat, dibuat tabel ringkasan.
- Keamanan: login dan peran. NIK hanya terlihat admin. Cadangan database berkala. Foto disimpan di penyimpanan aplikasi.
- Perangkat: form responsif untuk HP dan tablet. Mode offline tidak didukung.
- Keterlacakan: log aktivitas dan riwayat unggahan TQC.
- Deployment: Docker.

## 11. Metrik keberhasilan (usulan)

- Seluruh input RQC lewat aplikasi (Vue untuk roving, Filament untuk admin) dan tidak ada langkah manual di Google Sheet.
- Admin dapat menyetup model baru tanpa developer dan tanpa membuat dashboard baru.
- Angka dashboard sesuai dengan Looker untuk sampel tanggal dan cell, dengan selisih (rata-rata persentase lawan berbobot) yang bisa dijelaskan.
- Unggah ulang TQC tidak menggandakan data, dan hari tanpa defect tetap terhitung dengan penyebut 960.
- Waktu mengisi satu sesi RQC diukur saat uji coba, lalu ditetapkan targetnya.

## 12. Rencana rilis

1. Master dasar dan setup CTQ.
2. Form input RQC.
3. Dashboard RQC dari setup (meniru Looker).
4. Impor TQC dan hari produksi.
5. Angka gabungan, validasi terhadap Looker, masa berjalan paralel, dan impor data historis bila diperlukan.

## 13. Risiko

- Offline dan sinyal: aplikasi belum berjalan offline (PWA baru direncanakan). Bila sinyal di lantai produksi tidak stabil, input dapat gagal; draft lokal belum tersedia.
- Adopsi roving: perubahan dari AppSheet ke form Vue perlu pelatihan dan uji coba di HP.
- Selisih angka dengan Looker karena rumus berbeda.
- Format PO berbeda antar sumber (nol di depan), sehingga perlu penyeragaman.
- TQC hanya mencatat baris saat ada defect, sehingga penyebut harus disediakan lewat tabel hari produksi.
- Perubahan setup dapat mengubah arti riwayat bila tidak disalin ke hasil input.
- Data historis dari sheet lama perlu diputuskan apakah diimpor.

## 14. Asumsi dan pertanyaan terbuka

- Perangkat roving dan kestabilan sinyal belum diketahui.
- Satu sesi dapat mencakup beberapa area yang sedang berjalan (lihat `docs/decisions/0011`).
- Satu PO diasumsikan punya satu PWI no.
- Angka 960 diasumsikan berlaku sekali per cell per hari.
- Bobot 50:50 untuk pass rate master belum dikonfirmasi.
- Aturan minggu dalam bulan (MONTH WEEK), rentang bawaan dashboard, dan batas defect untuk tampilan bulanan belum ditentukan.
- Hak edit dan hapus input roving belum ditentukan.
- Belum diketahui apakah ERP dapat menyediakan output harian per cell.
- Belum diputuskan apakah data historis dari sheet lama diimpor.
