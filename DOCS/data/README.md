# data/ — Dataset referensi

Folder ini memuat dua jenis berkas:

1. **Dataset kanonik** yang dirujuk PRD/SRS (mis. satuan & konversi, daftar kegiatan, norma/dosis). Layanan
   yang memakainya menyalin file dari sini saat rilis dan memverifikasi field `version` di dalam file.
2. **Bahan sumber** dari klien (Excel RKAP kebun) dan ekstraknya — dipakai sebagai referensi analisis,
   **bukan** seed. Jangan diubah; versi baru dari klien disimpan sebagai berkas baru.

## Dataset kanonik

| File | Versi | Entitas | Pemilik seed | Rujukan |
| :--- | :--- | :--- | :--- | :--- |
| — | — | — | — | — |

## Bahan sumber (RKAP 2027 disusun kebun, diterima 2026-11-26)

| File | Unit | Isi |
| :--- | :--- | :--- |
| `RKAP Produksi KP Tahun  2027 (2).xlsx` | KP | Areal statemen, histori & rencana produksi 2027 |
| `RKAP Produksi Binanga Tahun  2027.xlsx` | BN | idem + laporan harian/mingguan panen |
| `RKAP Produksi Janji Matogu Tahun  2027 (3).xlsx` | JM | idem + rencana panen mingguan |
| `RKAP TM KP Tahun  2027 (2).xlsx` | KP | HPP, Pemel. TM, Panen, Angkutan, RKB, RKH, rekomendasi pupuk PPKS |
| `RKAP TM Binanga Tahun  2027.xlsx` | BN | idem |
| `RKAP TM JM Tahun  2027.xlsx` | JM | idem |
| `RKAP TBM II  KP Tahun  2027 (3).xlsx` | KP | Pemel. TBM II, RKB, RKH, dosis pupuk TBM |
| `RKAP TBM III  KP Tahun  2027 (1).xlsx` | KP | Pemel. TBM III, RKB, RKH, dosis pupuk TBM |
| `RKAP TBM II  BINANGA Tahun  2027.xlsx` | BN | Pemel. TBM II, RKB, RKH, dosis pupuk TBM |
| `RKAP BIBITAN KP Tahun  2027 (2).xlsx` | KP | RKA bibitan (PN & MN), RKB, RKH, dosis pupuk bibitan |
| `RKAP ternak KP Tahun  2027 (1).xlsx` | KP | RKA ternak lembu 82 ekor |
| `RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx` | semua kebun | **Templat** RKAP Biaya Umum (diterima 2026-11-27, kosong): 15 kelompok gaji staf & biaya umum, item per baris, kolom Jan–Des + Jumlah (K-26) |
| `rkap_excel_2027_baris_anggaran.csv` | semua | Ekstrak 673 baris anggaran dari lembar biaya di atas (kolom: unit, lembar, kelompok, uraian, satuan, volume, dosis, kebutuhan, tarif, rotasi, total) |

Analisis isi: `handover/Analisis_Excel_RKAP_Kebun_2027_2026-11-26.md`.

Aturan dataset kanonik: ubah isi → naikkan `version` di dalam file → perbarui tabel ini dan `CURRENT.md`
→ bila kontrak/versi yang dirujuk berubah, terbitkan revisi SRS.
