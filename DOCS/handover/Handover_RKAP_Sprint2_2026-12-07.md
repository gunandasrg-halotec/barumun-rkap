# Handover Sprint 2 — RKAP, 7 Desember 2026 (berjalan)

Status: **sprint berjalan**. Berkas ini diperbarui tiap increment. Bukan hasil uji penerimaan pengguna
dan bukan izin deploy.

## 1. Increment yang sudah dibuka

| Increment | Branch | Story | PR | Status |
| :--- | :--- | :--- | :--- | :--- |
| i1 — tampilan dasar | `sprint2/i1-tampilan` | S2-14, S2-03, S2-16 | [#17](https://github.com/gunandasrg-halotec/barumun-rkap/pull/17) | Menunggu review |
| i2 — impor data awal | `sprint2/i2-impor-data-awal` | S2-20, S2-11, S2-24, S2-23 | — | S2-20, S2-11, S2-24 selesai; **S2-23 belum dijalankan** (butuh staging + persetujuan, lihat §3C) |

### i1 — hasil verifikasi

`apps/web`: `npm run lint` bersih · `npm test` **65 tes lulus** (sebelumnya 59) · `npm run build` hijau.
`apps/api` dan `apps/mcp` tidak tersentuh.

Isu yang dibuka: `issues/Isu_Arsitek_Desimal_Ton_Mockup.md`, `issues/Isu_Arsitek_Isian_Target_Potongan_Sortasi.md`.

## 2. Lingkungan kerja lokal (Docker)

Mesin kerja tidak memiliki PHP maupun PostgreSQL. Atas keputusan pemilik produk (7 Des 2026),
verifikasi API dijalankan lewat Docker yang sudah terpasang:

1. `infra/docker`: `docker compose up -d --wait` (PostgreSQL 15, Redis, MinIO; `.env` lokal, tidak masuk Git).
2. Gambar PHP 8.4 CLI dengan ekstensi `pdo_pgsql`, `gd`, `zip` (sama dengan `apps/api/Dockerfile`), repo di-mount
   ke `/srv`, jaringan `docker_default`, `DB_HOST=postgres`.
3. Database `rkap_test` dibuat terpisah untuk PHPUnit (`apps/api/README.md`).

**Dasar sebelum perubahan i2** (branch `sprint2/i2-impor-data-awal` @ `main`):
`vendor/bin/pint --test` → **175 berkas PASS**; `vendor/bin/phpunit` → **149 tes, 2.315 assertion, OK**.

Lingkungan demo lokal: `AUTH_DRIVER=fake`, `MCP_FAKE=true`, tahun 2027 dibuka lewat `POST /api/v1/tahun`
sebagai `manajer.keuangan@rkap.test`. **Master satuan, bahan, dan harga belum terisi di lokal** — tidak ada
berkas sumbernya di repo — sehingga impor lokal menghasilkan banyak `ERR-IMP-03`/`ERR-IMP-10` yang tidak
muncul di server. Angka yang dilaporkan di §3 karena itu diambil dari **parser + CALC-01 langsung**, bukan dari
jalur impor lokal.

## 3. S2-20 — hasil investigasi

### 3.1 Dua penyebab yang berbeda

**(a) Pusat biaya kosong (TM, Panen, Angkutan, TBM III KP) — berkas tertahan, bukan gagal dibaca.**
`AlurImpor::simpan` menolak batch yang masih punya temuan bertingkat *galat* atau peringatan yang belum
dikonfirmasi; `rkap:impor-data-sumber` melaporkannya sebagai “tidak disimpan” dan melanjutkan ke berkas
berikutnya. Parser membaca seluruh lembar tanpa temuan tingkat berkas (lihat jumlah baris di §3.2), jadi
kosongnya keempat pusat biaya itu adalah **batch yang berhenti sebelum tersimpan**, bukan berkas yang gagal
dibaca.

**(b) Nilai TBM II dan Bibitan berbeda dari Excel — hasil hitung ulang CALC-01 ≠ total Excel.**
Impor menghitung ulang setiap baris dari operand (volume × dosis ÷ konversi × rotasi × tarif × faktor alokasi)
dan **tidak** memakai kolom *Total Biaya* Excel. Bila hasilnya berbeda, `PengolahanImpor` hanya mencatat
**peringatan `ERR-IMP-13`** (“Total hasil hitung ulang berbeda dari Excel”). Peringatan itu dapat dikonfirmasi,
dan opsi `--konfirmasi` pada `rkap:impor-data-sumber` mengonfirmasi **semua** peringatan selain `ERR-IMP-10`
sekaligus — termasuk `ERR-IMP-13` (selisih nilai), `ERR-IMP-12` (tarif diseragamkan), dan `ERR-IMP-11`
(harga janggal). Karena itu TBM II dan Bibitan **tersimpan dengan angka hasil hitung ulang**, tanpa seorang pun
meninjau selisihnya.

Angka hitung ulang TBM II KP yang saya reproduksi, **Rp 217.333.715**, persis sama dengan angka yang dilihat
pemilik produk di pohon anggaran. Jadi penyebab (b) terbukti, bukan dugaan.

### 3.2 Rekonsiliasi per berkas × pusat biaya

Sumber: `ParserExcel` jenis `excel_kebun_2027` atas berkas di `DOCS/data`, lalu CALC-01 atas operand hasil
parser. “Excel” = jumlah kolom *Total Biaya* pada baris yang sama.

| Berkas | Pusat biaya | Baris | Total Excel | Total hitung | Selisih | Baris berbeda |
| :--- | :--- | ---: | ---: | ---: | ---: | ---: |
| TM KP (2) | TM | 55 | 2.203.101.670 | 2.251.041.140 | +47.939.470 | 9 |
| | PNN | 16 | 710.902.635 | 686.102.635 | −24.800.000 | 2 |
| | ANG | 39 | 611.405.920 | 678.358.480 | +66.952.560 | 4 |
| TBM II KP (3) | TBM2 | 50 | 117.058.272 | **217.333.715** | +100.275.443 | 6 |
| TBM III KP (1) | TBM3 | 52 | 702.344.717 | 768.887.682 | +66.542.965 | 5 |
| Bibitan KP (2) | BIB | 85 | 130.890.803 | **50.400.203** | −80.490.600 | 4 |
| TM Binanga | TM | 47 | 594.943.080 | 547.484.590 | −47.458.490 | 7 |
| | PNN | 21 | 205.155.949 | 204.965.949 | −190.000 | 2 |
| | ANG | 31 | 186.964.000 | 168.464.000 | −18.500.000 | 2 |
| TBM II Binanga | TBM2 | 50 | 436.007.058 | 836.566.668 | +400.559.610 | 4 |
| TM JM | TM | 46 | 432.621.148 | 411.310.698 | −21.310.450 | 4 |
| | PNN | 21 | 148.788.128 | 148.608.128 | −180.000 | 2 |
| | ANG | 32 | 79.490.000 | 79.490.000 | 0 | 0 |
| Ternak KP (1) | TRN | 10 | 257.680.000 | 236.800.000 | −20.880.000 | 1 |

Selisih **tidak** menyebar rata: dari 555 baris biaya, hanya **52 baris** yang berbeda, dan beberapa di antaranya
menyumbang hampir seluruh selisih. Bibitan KP yang di aplikasi tercatat Rp 50.457.803 berbeda Rp 57.600 dari
angka hitung ulang murni di atas — sisa itu berasal dari penyeragaman harga master (`ERR-IMP-12`, K-07) yang
tidak ada di lokal.

### 3.3 Pola penyebab pada 52 baris itu

Semuanya bermuara pada **pembacaan operand** (`ParserExcel::operandLama`), bukan pada mesin hitung:

| Pola | Contoh | Excel | Hitung |
| :--- | :--- | ---: | ---: |
| Dosis ikut dikalikan padahal sudah terwujud di kolom volume | TBM II KP r88 `Bahan : Decis`, vol 0,9468 L × rot 12 × Rp 290.000 | 3.294.864 | 98.845.920 |
| Faktor jumlah pekerja/HK di rumus volume hilang | TM KP r17 `Pemeliharaan Jalan Manual`, 24 HK × 12 bln × Rp 65.000 | 18.720.000 | 780.000 |
| Rotasi terbaca padahal Excel tidak memakainya | TBM II KP r26 `Babat Gawangan`, 3 ha × Rp 250.000 | 750.000 | 4.087.500 |
| Volume terbaca dari kolom yang salah | Bibitan KP r31 `HK Pekerja Bibitan MN` | 58.500.000 | 1.950.000 |
| Satuan tarif ≠ satuan volume | ANG KP r43 `Minyak Gemuk`, 20 kg × Rp 2.100.000 | 4.200.000 | 84.000.000 |

Ini menguatkan isu yang sudah terbuka `issues/Isu_Arsitek_Harga_Dan_Operand_Impor.md`. Daftar lengkap 52 baris
(berkas, nomor baris Excel, uraian, operand, Excel vs hitung) ada pada keluaran skrip rekonsiliasi dan akan
dilampirkan pada PR i2.

### 3.4 Perbaikan (S2-20 butir 3) — operand dibaca dari rumus Excel

Commit `a14eb8b`. Kelima pola di §3.3 bermuara pada satu sebab: `operandLama` **menebak** operand dari kolom
Volume/Dosis, padahal Excel sendiri menyebutkan operandnya di rumus sel *Total Biaya*. `operandDariTotal`
membaca rumus itu dan memakai kolom yang betul-betul disebutnya:

| Basis kuantitas menurut rumus | Jumlah baris |
| :--- | ---: |
| kolom Kebutuhan (satuan baris ikut kolom Kebutuhan) | 531 |
| kolom Volume | 17 |
| kolom Dosis (mis. `=G*J*K` pada Gramoxon KP r34) | 7 |

Pembagi pada rumus menjadi `konversi`; faktor kuantitas selebihnya masuk ke `dosis`. Nilai asli Excel tetap ada
di `volume_excel`, `dosis_excel`, `satuan_excel`, `tarif_excel`. Bila sel Total bukan rumus perkalian bertarif,
pembacaan lama dipakai apa adanya.

**Hasil: baris yang berbeda turun dari 52 → 4, dan 11 dari 13 pusat biaya sama persis dengan Excel.**

| Berkas | Pusat biaya | Total Excel = Total hitung |
| :--- | :--- | ---: |
| TM KP (2) | TM · PNN · ANG | 2.203.101.670 · 710.902.635 · 611.405.920 |
| TBM II KP (3) | TBM2 | 117.058.272 |
| TBM III KP (1) | TBM3 | 702.344.717 |
| Bibitan KP (2) | BIB | 130.890.803 |
| Ternak KP (1) | TRN | 257.680.000 |
| TBM II Binanga | TBM2 | 436.007.058 |
| TM Binanga | PNN · ANG | 205.155.949 · 186.964.000 |
| TM JM | PNN · ANG | 148.788.128 · 79.490.000 |

Sisa empat baris ada di TM Binanga (−3.368.490) dan TM JM (−5.410.450): baris *"Bahan : Dolomit"* yang sel
Totalnya **diketik tangan** `10272700` — angka yang sama pada dua baris bertarif berbeda, di dua berkas unit
berbeda, jadi tidak dapat diturunkan dari operand mana pun. Baris itu tetap memunculkan `ERR-IMP-13` untuk
diputuskan manusia; lihat `issues/Isu_Arsitek_Total_Dolomit_Diketik_Tangan.md`.

Uji acuan (`ParserExcelTest`): total CALC-01 per pusat biaya untuk delapan workbook KP/Binanga/JM, ditambah
satu uji per bentuk rumus (Kebutuhan, Dosis, dua kolom kuantitas, alokasi tarif).

### 3.5 Rekonsiliasi dan konfirmasi (S2-20 butir 4–5)

Commit `a131dda`.

- `rkap:impor-data-sumber` mencetak per berkas: Total Excel, total hitung ulang, dan selisih **per pusat
  biaya**, berikut jumlah baris yang belum punya sub-kategori PDO. Pusat biaya yang berselisih ditandai
  peringatan.
- `--konfirmasi` **tidak lagi** menyentuh `ERR-IMP-10/11/12/13`; tombol konfirmasi borongan di layar Impor
  Excel juga tidak. Keempatnya mengubah angka anggaran, jadi dikonfirmasi orang per baris (tombol per baris
  tetap ada).
- Layar Impor Excel: tabel rekonsiliasi per pusat biaya kini punya baris **Jumlah \<unit\>**, dan jumlah baris
  tanpa sub-kategori disebut tepat di atas tombol Simpan.

**Catatan untuk S2-23:** impor ulang data awal 2027 kini dapat dijalankan. Yang akan muncul sebagai peringatan
tersisa adalah empat baris Dolomit di atas, ditambah `ERR-IMP-12` (penyeragaman harga master, K-07) yang tidak
dapat diperiksa di lokal karena master harga kosong.

### 3.6 Hasil uji sesudah perbaikan

Sesudah S2-20: `pint` 175 berkas PASS · `phpunit` 152 tes / 2.386 assertion OK (dasar 149 / 2.315);
web lint bersih, 60 tes (dasar 59), build hijau.

**Sesudah seluruh i2 (S2-20, S2-11, S2-24):** `apps/api` `vendor/bin/pint --test` → **176 berkas PASS** ·
`vendor/bin/phpunit` → **157 tes, 2.421 assertion, OK**. `apps/web`: `npm run lint` bersih · `npm test`
**61 tes** · `npm run build` hijau. Migrasi baru diuji `migrate:rollback` lalu `migrate` ulang.

## 3A. S2-11 — pos anggaran default Pemeliharaan TM

Commit `9db294e`. Pos kelompok Pemeliharaan TM diambil dari `kegiatan.pos_anggaran_default` baris pertamanya;
selama kolom itu kosong, kelompok TM masuk `belum_terpetakan` dan unit tidak pernah *siap* (SRS-33 syarat 7).

- `PosAnggaran::bawaanKegiatanTm` menurunkan pos dari nama kegiatan (S1-01 butir 4): pemupukan dan jangkos →
  **A3**, jalan dan parit → **A5**, sisanya (gaji mandor, pemeliharaan tanaman, tunas, lain-lain) → **A4**.
- `rkap:isi-master` kini menerima master **`kegiatan`**; pos yang disebut berkas dipakai apa adanya, jadi
  pilihan ADMIN tidak ditimpa. ADMIN tetap dapat mengubahnya lewat master kegiatan (API-12, FR-RKP-16).
- Migrasi `2026_12_07_000001_pos_default_kegiatan_tm` mengisi kegiatan TM dan kelompok TM yang sudah ada dan
  masih kosong. `down()` sengaja tidak mengosongkan apa pun — pos pilihan orang tidak dapat dibedakan dari
  isian migrasi. **Diuji `migrate:rollback` lalu `migrate` ulang: keduanya bersih.**

## 3B. S2-24 — Gaji & Biaya Umum untuk unit ternak

Commit `85087b0`.

| Kriteria | Hasil |
| :--- | :--- |
| 1. Unit ternak boleh punya `GSK`/`BUM` | `PUSAT_JENIS['ternak']` = `TRN, PTR, GSK, BUM, INN`. Unit ternak yang **sudah** dibuka mendapat keduanya saat pertama kali menyimpan, lewat jalur yang sama seperti kebun. |
| 2. Pilihan unit KP, KP-Ternak, BN, JM, SS | Layar *Gaji & Biaya Umum* kini menampilkan unit kebun **dan** ternak (bukan HO, bukan proyek), dengan keterangan pos A6 (kebun) / T (ternak) seperti mockup `#/umum`. |
| 3. Pos default `GSK`/`BUM` ternak = `T` | `PosAnggaran::bawaan` menerima jenis unit; diteruskan dari `BiayaUmumController`, `NominalBulananController`, dan `PengolahanImpor`. |
| 4. Impor `biaya_umum` untuk KP-Ternak | `AlurImpor::unggah` menerima templat itu untuk unit ternak; templat teknis kebun lainnya tetap ditolak (422). |
| 5. Uji | `PosBaruUnitTernakTest`, `ModulAnggaranTest` (pos T vs A6), `ImporExcelApiTest`, Vitest `Anggaran.test.tsx`. |

## 3C. S2-23 — impor ulang data awal 2027: **belum dijalankan**

Perbaikan yang menjadi prasyaratnya (S2-20, S2-11, S2-24) sudah selesai, tetapi impornya **belum dilakukan**
dan tidak dapat dilakukan dari sesi ini:

- Impor harus dijalankan di **staging** lebih dulu, dan `--sebagai` wajib menunjuk pengguna sungguhan yang
  pernah masuk. Lingkungan lokal tidak punya master satuan/bahan/harga, jadi setiap baris berhenti di
  `ERR-IMP-03`/`ERR-IMP-10` dan angkanya tidak mewakili staging.
- Pemetaan `ERR-IMP-10` dan usulan sub-kategori PDO adalah keputusan **Manajer Keuangan** di layar Impor
  Excel, bukan keputusan sesi ini.
- Bagian **Gaji & Biaya Umum** menunggu templat terisi dari unit (X-04, 14–18 Des).

### Tabel rekonsiliasi untuk disetujui sebelum impor (S2-23 kriteria 2)

Sumber: `ParserExcel` + CALC-01 atas berkas di `DOCS/data` sesudah perbaikan operand. "Total aplikasi" di
staging akan sama dengan kolom *Total hitung* ini, kecuali penyeragaman harga master (`ERR-IMP-12`, K-07)
yang hanya terlihat bila master harga terisi.

| Unit | Pusat biaya | Total Excel | Total hitung | Selisih | Penyebab |
| :--- | :--- | ---: | ---: | ---: | :--- |
| KP | TM | 2.203.101.670 | 2.203.101.670 | 0 | — |
| KP | PNN | 710.902.635 | 710.902.635 | 0 | — |
| KP | ANG | 611.405.920 | 611.405.920 | 0 | — |
| KP | TBM2 | 117.058.272 | 117.058.272 | 0 | — |
| KP | TBM3 | 702.344.717 | 702.344.717 | 0 | — |
| KP | BIB | 130.890.803 | 130.890.803 | 0 | — |
| KP-Ternak | TRN | 257.680.000 | 257.680.000 | 0 | — |
| BN | TM | 594.943.080 | 591.574.590 | −3.368.490 | 2 baris Dolomit bertotal ketik tangan (isu terbuka) |
| BN | PNN | 205.155.949 | 205.155.949 | 0 | — |
| BN | ANG | 186.964.000 | 186.964.000 | 0 | — |
| BN | TBM2 | 436.007.058 | 436.007.058 | 0 | — |
| JM | TM | 432.621.148 | 427.210.698 | −5.410.450 | 2 baris Dolomit bertotal ketik tangan (isu terbuka) |
| JM | PNN | 148.788.128 | 148.788.128 | 0 | — |
| JM | ANG | 79.490.000 | 79.490.000 | 0 | — |

**Persetujuan pemilik produk:** _belum_ — tabel ini yang perlu disetujui sebelum impor staging disimpan,
dan rekonsiliasi staging disetujui sebelum impor produksi.

### Langkah di staging (urut)

1. Dry run per unit, tanpa `--simpan`:
   `php artisan rkap:impor-data-sumber --sebagai=<email Manajer Keuangan> --unit=KP`
   (lalu `--unit=BN`, `--unit=JM`, `--unit=KP-TERNAK`). Perintah mencetak sendiri tabel Total Excel vs Total
   hitung per pusat biaya dan jumlah baris tanpa sub-kategori.
2. Bersihkan batch lama yang tertahan: tambahkan `--bersihkan`. Penggantian data KP yang selisih (TBM II,
   Bibitan) lewat **jalur impor**, bukan `DELETE` di database.
3. Manajer Keuangan menyelesaikan `ERR-IMP-10` dan pemetaan sub-kategori di layar Impor Excel. **Jangan**
   memakai `--konfirmasi` untuk peringatan selisih nilai/tarif — sejak commit `a131dda` opsi itu memang tidak
   lagi menyentuh `ERR-IMP-10/11/12/13`.
4. Simpan per berkas, lalu bandingkan total pohon anggaran dengan tabel di atas.
5. Jalankan **Validasi unit** untuk KP, KP-Ternak, BN, JM; catat syarat SRS-33 yang belum terpenuhi.
6. Produksi hanya **setelah** rekonsiliasi staging disetujui pemilik produk.

## 4. Status dependensi eksternal

| Kode | Isi | Status |
| :--- | :--- | :--- |
| X-01 | PDO `ditransfer` pada `budget_usage` | belum rilis |
| X-02 | Panen PNN-T-04 (potongan sortasi) | belum rilis |
| X-03 | Panen: harga transaksi Rp 0 di beberapa bulan 2026 | belum diperbaiki |
| X-04 | Templat Gaji & Biaya Umum terisi dari KP, KP-Ternak, BN, JM, SS | dijadwalkan 14–18 Des |

## 5. Isu yang dibuka pada sprint ini

| Berkas | Isi |
| :--- | :--- |
| `issues/Isu_Arsitek_Desimal_Ton_Mockup.md` | Mockup memakai dua aturan desimal tonase (`#/dasbor` 0, `#/bulanan` 1). |
| `issues/Isu_Arsitek_Isian_Target_Potongan_Sortasi.md` | Isian target potongan sortasi belum ada di mockup maupun aplikasi. |
| `issues/Isu_Arsitek_Total_Dolomit_Diketik_Tangan.md` | Empat baris Dolomit (TM Binanga, TM JM) bertotal ketik tangan yang tidak konsisten di Excel. |
