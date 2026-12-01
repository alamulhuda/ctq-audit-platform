# 0001 — Keputusan awal

Tanggal: 30 Oktober 2026
Status: dikunci

## Keputusan

| Topik | Keputusan |
|---|---|
| Struktur | Satu aplikasi Laravel (monorepo): Filament di `/admin`, Inertia+Vue di `/` |
| Database | MySQL, nama `ctq_audit` |
| Role | `roving`, `admin`, `pembaca` (pembaca = auditor, read-only) |
| Login | Satu field menerima **NIK atau email**, di Filament dan Vue `/login` |
| User | `nik` unik; `email` tetap ada; `is_active` |
| Akses Filament | Semua role; menu mengikuti role |
| Akses dashboard Vue | `admin` + `pembaca` |
| PO | Resource sendiri di grup Setup/Master |
| RQC | Input roving langsung di Filament (tidak ada impor) |
| TQC | Impor CSV/XLSX untuk trial; XLSX dibaca dari sheet aktif |
| Penyebut TQC | 960 per cell per hari |
| Defect rate RQC | Total defect area / 20 per sesi |
| Pass rate | RQC, TQC, Master 50:50, Gabungan sampel (semua ditampilkan) |
| Defect rate | 1 − pass rate |
| Ambang | Harian 20%, mingguan 5% |
| Minggu | Senin–Jumat |
| Foto | Disk `public` lokal |
| Data historis | Impor dari CSV (182.053 baris, 2 Jan–29 Okt 2026) |
| Docker | Fase akhir |
| Sanctum | Dihapus (tidak dipakai) |

## Catatan implementasi

- Cell bisa berganti model antar hari; penyebut TQC tetap 960 per cell per hari.
- Data Sabtu diabaikan dari agregasi mingguan, tetap tampil di harian.
- Cell historis yang belum ada di master: auto-create saat preview impor, bisa dikoreksi.
- Duplikat impor: dedupe exact; qty berbeda dijumlahkan.
- Kolom 14 CSV (tanpa judul) = `defect_code`; kolom 15 = qty defect; kolom 16 `qty_check` diabaikan untuk penyebut.

## Belum final

- File contoh `.xls` ERP untuk verifikasi parser.
- Referensi UI Data Studio untuk home page.
- Cakupan akhir data historis (semua 2026 atau sebagian).
