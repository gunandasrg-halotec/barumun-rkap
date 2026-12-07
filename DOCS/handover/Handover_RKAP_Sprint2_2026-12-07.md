# Handover Sprint 2 — RKAP, 7 Desember 2026 (berjalan)

Status: **sprint berjalan**. Berkas ini diperbarui tiap increment. Bukan hasil uji penerimaan pengguna
dan bukan izin deploy.

## 1. Increment yang sudah dibuka

| Increment | Branch | Story | PR | Status |
| :--- | :--- | :--- | :--- | :--- |
| i1 — tampilan dasar | `sprint2/i1-tampilan` | S2-14, S2-03, S2-16 | [#17](https://github.com/gunandasrg-halotec/barumun-rkap/pull/17) | Menunggu review |
| i2 — impor data awal | `sprint2/i2-impor-data-awal` | S2-20, S2-11, S2-24, S2-23 | — | Investigasi S2-20 selesai; perbaikan belum |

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

### 3.4 Yang akan dikerjakan sesudah ini (S2-20 butir 3–5)

1. Perbaikan `operandLama` per pola di §3.3, dengan uji acuan memakai berkas KP
   (`issues/Isu_Arsitek_Uji_Acuan_Rumus_Excel.md`).
2. `rkap:impor-data-sumber` mencetak **Total Excel vs Total hitung per pusat biaya** di akhir setiap berkas, dan
   `--konfirmasi` **tidak lagi** mengonfirmasi `ERR-IMP-11/12/13` (selisih nilai dan tarif) — hanya peringatan
   lain. Keputusan selisih tetap milik manusia.
3. Pratinjau impor di layar menampilkan Total Excel vs Total hitung per pusat biaya, selisih, dan jumlah baris
   tak terpetakan sebelum tombol Simpan.

**Catatan penting untuk S2-23:** sampai butir 1 selesai, impor ulang akan menghasilkan angka yang berbeda dari
Excel pada 52 baris itu. Impor ulang data awal 2027 karena itu dijalankan **setelah** perbaikan operand, bukan
sebelumnya.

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
