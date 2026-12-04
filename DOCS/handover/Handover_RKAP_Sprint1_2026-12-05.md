# Handover Sprint 1 — Penyempurnaan RKAP, 5 Desember 2026

Status: implementasi dan verifikasi otomatis lokal. **Bukan** hasil uji penerimaan pengguna dan
bukan izin deploy. Seluruh pekerjaan ada pada tujuh branch `sprint1/i1…i7` dengan satu PR per
increment (§3 `planning/Sprint1_Planning_RKAP.md`).

## 1. Story selesai

| ID | Story | Poin | Increment / PR |
| :--- | :--- | :---: | :--- |
| S1-01 | Master & skema pos anggaran OPEX/CAPEX | 8 | i1 — PR #4 |
| S1-02 | Mesin hitung OPEX/CAPEX, COP kebun, laba, EBITDA | 8 | i1 — PR #4 |
| S1-03 | Pos baru FR-RKP-15 dan unit Ternak | 5 | i2 — PR #5 |
| S1-04 | Dasbor, Draft RKAP, arus kas dipisah OPEX/CAPEX | 5 | i2 — PR #5 |
| S1-05 | API-70 Anggaran Tahunan | 8 | i3 — PR #6 |
| S1-06 | Layar Anggaran Tahunan + rincian per item biaya | 5 | i3 — PR #6 |
| S1-07 | Ekspor Excel Anggaran Tahunan per lembar | 3 | i3 — PR #6 |
| S1-10 | Menu Overview / Penyusunan (NFR-11) | 2 | i4 — PR #7 |
| S1-11 | Sidebar dapat disembunyikan (NFR-12) | 2 | i4 — PR #7 |
| S1-12 | Gaya tabel seragam | 3 | i4 — PR #7 |
| S1-08 | Mode Presentasi — Anggaran per pos | 5 | i5 — PR #8 |
| S1-09 | Mode Presentasi — Ringkasan per bulan | 3 | i5 — PR #8 |
| S1-13 | Serapan vs PDO: angka *Ditransfer* | 3 | i6 — PR #9 |
| S1-14 | KPI potongan sortasi & harga bersih (K-37) | 3 | i7 — PR #10 |
| | **Total** | **63** | |

Tidak ada story yang bergeser. PR disusun bertumpuk (i2 berbasis i1, dan seterusnya) karena tiap
increment bergantung pada yang sebelumnya; GitHub mengalihkan basis ke `main` saat PR sebelumnya
di-merge. Urutan merge: #4 → #5 → #6 → #7 → #8 → #9 → #10.

## 2. Kode PRD/SRS yang tercakup

`BR-STR-01/02`, `BR-HIT-05/06/07/08`, `BR-TRK-01`, `BR-HO-01`, `BR-PND-01`,
`FR-RKP-01/15/16`, `FR-LAP-01/02/07/08`, `FR-DAT-09`, `FR-PDO-02`, `FR-VAL-01`,
`NFR-08/11/12`, `ENT-04/06/09/14/23/30/32/35`, `SRS-04`, `SRS-09/09a`, `SRS-11`, `SRS-30/31/32/33/37`,
`CALC-02/04/07/08/10`, `API-12/16/21/24/25/60/61/63/65/70/71`, `MCP-04/08/13`,
`PDO-MCP-03`, `PNN-T-04`, `ERR-RKP-01/04`, `ERR-MCP-02`, `K-17/35/36/37`.

## 3. Reproduksi dan hasil verifikasi

- **API**: PHP 8.4 (ekstensi `pdo_pgsql`, `mbstring`, `dom`, `gd`, `zip`), PostgreSQL 15 dengan DB
  **`rkap_test`**. Di `apps/api`: `composer install`, `vendor/bin/pint --test`, `vendor/bin/phpunit`.
  Hasil akhir: **125 tes, 2.164 assertion** (sebelum sprint: 93 tes). Pint: **163 berkas PASS**.
- **Web**: Node 22. Di `apps/web`: `npm ci`, `npm run lint`, `npm test`, `npm run build`.
  Hasil akhir: **56 tes lulus** (sebelum sprint: 35), lint dan build hijau.
- **MCP RKAP**: di `apps/mcp`: `npm ci`, `npm run lint`, `npm test` — hijau.
- **Migrasi**: `2026_12_04_000063_create_pos_anggaran` dan `2026_12_04_000064_pemetaan_mekari_pos_anggaran`
  diuji `migrate:rollback` lalu `migrate` ulang.

### Catatan lingkungan

- `apps/web/package-lock.json` hanya memuat binding `@rolldown/binding-linux-*`. Di mesin
  **macOS** `npm ci` berhasil tetapi `npm test`/`npm run build` gagal dengan
  *Cannot find native binding*. Jalan keluar tanpa menyentuh lockfile:
  `npm i --no-save --no-package-lock @rolldown/binding-darwin-x64@<versi rolldown>`.
  CI (ubuntu) tidak terpengaruh.
- Batas waktu Vitest dinaikkan ke 20 detik di `vite.config.ts`: interaksi `userEvent` pada tabel
  lebar melewati batas 5 detik bawaan di mesin lambat dan membuat uji lama tidak stabil.

## 4. Isu yang dibuka

| Berkas | Isi | Status |
| :--- | :--- | :--- |
| `issues/Isu_Arsitek_Baris_Biaya_Arus_Kas_Pos_vs_Pusat.md` | PRD FR-LAP-07 menuliskan baris BIAYA arus kas **per pos anggaran**, SRS-30 menuliskan **per pusat biaya**. Implementasi mengikuti SRS-30 (aturan backlog: SRS untuk detail teknis). | Menunggu keputusan arsitek |
| `issues/Isu_PDO_Ditransfer_BudgetUsage.md` | **X-01** — field `ditransfer` pada `GET /integration/budget-usage` dan tool `budget_usage` belum tersedia. | Menunggu tim `barumun-pdo` / `mcp-pdo` |
| `issues/Isu_Panen_Potongan_Sortasi.md` | **X-02** — field `kg_kirim`, `potongan_kg`, `potongan_persen` pada `get_realisasi_bulanan` (PNN-T-04) belum tersedia. | Menunggu tim Aplikasi Panen / `mcp-panen` |

## 5. Status dependensi eksternal

- **X-01 (PDO `ditransfer`)** — **belum rilis**. Sisi RKAP toleran: field hilang → `null`; layar
  Serapan menulis `—` pada kolom *Ditransfer* dan kartu *Ditransfer s.d. <bulan>* disertai catatan
  sumber. Fixture 2027 memuat `ditransfer`; fixture 2026 sengaja tidak, sebagai uji keadaan
  sebelum rilis. Bila PDO mengirim `ditransfer > final`, RKAP menolak dengan `ERR-MCP-02`.
- **X-02 (Panen PNN-T-04)** — **belum rilis**. KPI `potongan_sortasi_persen.realisasi` tetap
  `null`; anggaran sudah dihitung dari ENT-14 `target_potongan_sortasi`. Realisasi `harga_bersih`
  juga memerlukan realisasi pos **A2** per unit, yang belum tersedia di blok `kpi` — dicatat di isu
  X-02 untuk iterasi berikutnya.

## 6. Keterbatasan yang diketahui (tidak ada TODO diam-diam)

- Impor Excel baris `nominal_bulanan` masih terbatas pada pusat biaya `GSK`/`BUM` (IS-08: templat
  HO, pendapatan lain-lain, dan ternak menyusul). Pengisian `PDL`, `PTR`, dan `HBB` dilakukan lewat
  grid nominal bulanan di pohon anggaran unit.
- Kelompok **Pemeliharaan TM** tidak mendapat pos otomatis sampai `kegiatan.pos_anggaran_default`
  diisi ADMIN (SRS-09a). Sebelum itu biayanya masuk baris `belum_terpetakan` (CALC-10) dan unit
  tidak *siap* (SRS-33 syarat 7). Ini perilaku yang dikehendaki dokumen, bukan cacat.
- Mode Presentasi: jsdom tidak menyediakan Fullscreen API, sehingga uji otomatis hanya mencakup
  jalur **fallback** (lapisan penuh jendela). Perilaku Fullscreen API diuji manual di peramban.
- Templat HO dan data Sosa (K-12) tetap "belum diisi" — di luar cakupan sprint.
- Tangkapan layar belum dilampirkan pada PR karena lingkungan staging belum tersedia; perbandingan
  layar ↔ mockup dilakukan pemilik produk pada review increment.

## 7. Langkah uji staging

1. Merge PR berurutan #4 → #10, lalu jalankan migrasi RKAP (dua migrasi baru) di staging.
2. Nonaktifkan `MCP_FAKE`; pasang URL dan token `mcp-pdo`, `mcp-panen`, `mcp-pmo`, `mekari-jurnal`
   lewat secret manager. Jalankan worker dan scheduler sesuai README.
3. **Data dasar**: isi `kegiatan.pos_anggaran_default` (ADMIN) agar kelompok Pemeliharaan TM
   terpetakan ke A3/A4/A5; periksa pos tiap kelompok lewat API-71. Isi `target_potongan_sortasi`
   per kebun di Kalender & Asumsi.
4. **Pemetaan Mekari** (ENT-32): petakan akun pendapatan TBS per unit, pendapatan lain-lain,
   pendapatan ternak (`KP-Ternak`), dan beban bunga (HO).
5. **Layar yang diperiksa terhadap mockup**: Dasbor (6 kartu), Draft RKAP (kolom OPEX/CAPEX/COP/Laba),
   Anggaran Tahunan (filter, rincian per item biaya, 12 bulan, unit sebagai kolom, ekspor Excel
   per lembar, mode Presentasi), Anggaran & Realisasi (subtotal OPEX/CAPEX, mode Presentasi),
   Serapan vs PDO (kolom Ditransfer), navigasi Overview/Penyusunan, tombol ☰, dan gaya tabel.
6. **Uji lebar layar** untuk mode Presentasi pada 1366 px dan 1920 px (§7 planning).
7. Verifikasi kontrak MCP di staging (SRS-50) — terutama `budget_usage` dan
   `get_realisasi_bulanan` — dan konfirmasi nominal BN/JM yang terpisah (K-34).
