# Isu Panen — luas dan pokok blok di `list_blok` belum mutakhir (X-06)

**Untuk** : Tim Aplikasi Panen · cc Arsitek & Pemilik Produk RKAP · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-06
**Acuan** : SRS RKAP v1.0 `MCP-05`/`MCP-06`, `ENT-15`/`ENT-16`, PRD `FR-DAT-03` · K-20
**Status** : Terbuka
**Memblokir** : Tidak lagi — ada jalan keluar sementara, tetapi angkanya tidak bersumber dari Panen

## Kondisi sekarang

`areal_statemen` RKAP menyimpan cuplikan luas dan pokok per blok dari Panen
(`list_blok`), ditambah fase yang dipilih manusia. Untuk tiga kebun yang workbook RKAP
2027-nya sudah ada, angka Panen berbeda jauh dari areal statemen kebun:

| Unit | Blok | Panen `list_blok` | Lembar "Areal Statemen" workbook |
| :--- | :--- | ---: | ---: |
| BN | I A | 2 ha, 236 pokok, tanam 1998 | 10,60 ha, 1.678 pokok |
| BN | I B | 2 ha, 236 pokok | 10,65 ha, 1.415 pokok |
| BN | I C | 2 ha, 236 pokok | 10,06 ha, 1.685 pokok |
| JM | I A | 2 ha, 236 pokok, tanam 1998 | 11,59 ha, 1.530 pokok, tanam 2008 |
| JM | I B | 2 ha, 236 pokok | 10,11 ha, 1.335 pokok |
| JM | I C | 2 ha, 236 pokok | 10,22 ha, 1.346 pokok |
| KP | II C | 29,93 ha, 3.253 pokok | 24,14 ha, 3.253 pokok |

Total TM Binanga menurut Panen 6 ha; menurut workbook 31,31 ha — angka yang dipakai
seluruh lembar biaya TM Binanga 2027. Karena luas TM adalah pengali rencana produksi
(`MesinAnggaran::produksi`), memakai angka Panen akan membuat seluruh rencana produksi
dan pendapatan Binanga dan Janji Matogu salah besar.

Penamaan blok juga berbeda untuk TBM Kota Pinang: workbook menulis `III - A` (tanam
2024) dan `IV-A` (tanam 2025), Panen menulis `TBM2` dan `TBM1`. Luas dan pokoknya cocok
persis (31,68 ha / 4.549 pokok dan 5,45 ha / 789 pokok), jadi yang berbeda hanya namanya.

Diverifikasi lewat `mcp__barumun-panen__list_blok` untuk BN, JM, KP pada 6 Desember 2026,
dan lembar "Areal Statemen"/"Areal statmen" di sepuluh workbook `DOCS/data`.

## Yang diharapkan dokumen

SRS `MCP-05`/`MCP-06` menempatkan Panen sebagai sumber blok, luas, dan pokok; `ENT-15`
menyimpannya sebagai cuplikan bertanggal. Dokumen tidak menyediakan jalur lain bila
sumbernya belum mutakhir.

## Usulan

1. **Panen**: perbarui luas, pokok, dan tahun tanam blok BN, JM, dan KP agar sama dengan
   areal statemen kebun 2027, dan samakan penamaan blok TBM Kota Pinang (atau sediakan
   alias resmi) sehingga RKAP tidak perlu memetakan nama sendiri.
2. **RKAP, sementara**: pemilik produk menetapkan lembar areal statemen workbook sebagai
   acuan untuk pengisian 2027. Perintah `rkap:isi-areal` mengambil luas, pokok, dan tahun
   tanam dari workbook, tetapi tetap memakai **id blok Panen** sebagai `blok_ref` supaya
   RKB, ekspor, dan layar menunjuk blok yang sama. Pemasangan nama yang berbeda ada di
   `apps/api/database/data/alias_blok_areal.json`.
3. Setelah Panen mutakhir, pengisian berikutnya kembali memakai angka Panen dan berkas
   alias dapat dihapus.

Catatan: satu blok di workbook Binanga memuat beberapa tahun tanam dalam satu blok
(I A: 1998, 2009, 2023, 2025), sedangkan `areal_statemen` menyimpan satu fase per blok.
Untuk sekarang luas dan pokoknya dijumlahkan dan fase diambil dari potongan terluas —
sama dengan baris "Jumlah" di workbook. Bila komposisi umur dalam satu blok perlu
dipertahankan, strukturnya perlu diubah di PRD/SRS.

## Keputusan

<diisi arsitek/pemilik produk>
