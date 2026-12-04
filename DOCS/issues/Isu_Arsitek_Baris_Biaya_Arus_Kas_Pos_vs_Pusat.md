# Isu Arsitek — Baris BIAYA laporan arus kas: pos anggaran atau pusat biaya?

**Untuk** : Arsitek / BA — PT Halotec Indonesia · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-04
**Acuan** : PRD v1.0 FR-LAP-07 · SRS RKAP v1.0 SRS-30, API-63, CALC-10 · Mockup `#/bulanan`
**Status** : Terbuka
**Memblokir** : Tidak — S1-04 dikerjakan mengikuti SRS-30 (pusat biaya)

## Kondisi sekarang

`API-63 /laporan/arus-kas` membangun bagian **BIAYA** dari **pusat biaya** (`pusat_biaya.kode`,
SRS-09), karena hanya pusat biaya yang memiliki pemetaan ke realisasi PDO per sub-kategori
(`peta[$ref][$subkategori][$pusat]` di `App\Services\LaporanRkap::arusKas`). Pada Sprint 1 i2 baris
itu dikelompokkan menjadi **OPEX** dan **CAPEX** dengan subtotal masing-masing, memakai golongan pos
anggaran dari pusat biayanya (`PosAnggaran::golonganPusat`).

## Yang diharapkan dokumen

Kedua dokumen berbeda untuk level baris yang sama:

- **SRS RKAP SRS-30**: "BIAYA dipisah **OPEX** (per **pusat biaya** golongan opex; subtotal) dan
  **CAPEX** (`TBM1..3`, `BIB`, `INV`, `INN`; subtotal)".
- **PRD FR-LAP-07**: "**BIAYA** dipisah **OPEX** (per **pos anggaran A1–A6, T, B1–B3**, dapat dirinci
  per unit) dan **CAPEX** (**C1–C4**)".

Satu pusat biaya dapat terbagi ke beberapa pos (BR-STR-01: Pemeliharaan TM → A3, A4, A5), sehingga
kedua rumusan menghasilkan jumlah dan label baris yang berbeda.

## Usulan

1. Bila **PRD** yang berlaku: baris BIAYA dipecah per pos anggaran (CALC-10). Perlu keputusan
   tambahan untuk **realisasi**, karena realisasi PDO datang per sub-kategori dan tidak dapat
   dipecah ke beberapa pos dalam satu pusat biaya — kemungkinan besar perlu baris
   "Belum terpetakan ke pos anggaran" sejajar dengan baris "Belum terpetakan ke pusat biaya" (K-32).
2. Bila **SRS** yang berlaku: PRD FR-LAP-07 disunting di tempat menjadi "per pusat biaya,
   dikelompokkan OPEX dan CAPEX".

Implementasi saat ini mengikuti usulan (2) sesuai aturan backlog ("SRS untuk detail teknis").

## Keputusan

<diisi arsitek/pemilik produk>
