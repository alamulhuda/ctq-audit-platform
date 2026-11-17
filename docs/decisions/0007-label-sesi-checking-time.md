# 0007 — Checking time sebagai label sesi

Tanggal: 17 November 2026
Status: dikunci
Mengubah: `0002-vue-input-rqc-dan-role-auditor.md`
Direvisi sebagian: `0008-target-sesi-per-cell.md`

## Keputusan

| Topik | Keputusan |
|---|---|
| Arti | `checking_time` = label sesi pengecekan: `Pagi` atau `Sore` |
| Bukan | shift, jam mulai/selesai, atau waktu aktual pengecekan |
| Jam kerja | tidak konstan; tidak disimpan, tidak dijadikan window, tidak divalidasi |
| Pilihan sesi | roving bebas memilih `Pagi` atau `Sore` |
| Sampel | 20 pcs per sesi, bukan pasang |
| Target | 2 sesi per hari per cell (40 pcs); area tidak menambah target (lihat `0008`) |
| Laporan | pass rate tetap agregat harian; tidak ada laporan per sesi |
| Koreksi roving | boleh mengoreksi sesinya sendiri: checking time, cell, PO, dan item. Tanggal, model, dan area terkunci |
| Hapus sesi | tetap tidak ada; koreksi lewat edit |
| Nilai internal | `MORNING`/`AFTERNOON` dan nama kolom `checking_time` dipertahankan |
| Label UI | "Checking Time"; istilah "Shift" dihapus |

## Alasan

- Jam kerja berubah-ubah, sehingga mengunci pagi 07–11 dan sore 13–17 akan
  salah begitu jadwal bergeser (lembur, Ramadan, atau perubahan lain).
- Tidak ada jam aktual yang dicatat, jadi `Pagi`/`Sore` cukup sebagai penanda
  sesi ke-1 dan ke-2 untuk menghitung penyebut 2 × 20 pcs.
- Laporan pass rate tidak membutuhkan dimensi sesi, sehingga dashboard tidak
  perlu diubah.

## Konsekuensi

- Tidak ada migration, setting baru, atau perubahan agregasi dashboard.
- Tidak ada auto-suggest sesi berdasarkan jam berjalan.
- Label UI, label admin, dan header ekspor CSV memakai "Checking Time".
  Pesan validasi tetap memakai "waktu pengecekan".
- Aturan "Roving tidak bisa edit" di `0002` digantikan bagian koreksi roving
  pada keputusan ini. `0002` tetap disimpan sebagai riwayat.
