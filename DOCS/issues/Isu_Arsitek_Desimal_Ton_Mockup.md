# Isu Arsitek — Aturan desimal tonase berbeda antar layar mockup

**Untuk** : Arsitek PT Halotec · **Dari** : Claude Code (Sprint 2, increment i1)
**Tanggal** : 2026-12-07
**Acuan** : Mockup v0.1 `#/dasbor` (baris 427) dan `#/bulanan` (baris 883/914) · PRD v1.0 FR-LAP-01, FR-LAP-07 ·
SRS RKAP v1.0 SRS-30 · `planning/Sprint2_Backlog_RKAP.md` S2-03
**Status** : Terbuka
**Memblokir** : Tidak — S2-03 sudah dikerjakan dengan aturan tunggal (lihat Usulan)

## Kondisi sekarang

Mockup memakai dua aturan desimal untuk tonase yang sama:

| Layar mockup | Kode | Hasil |
| :--- | :--- | :--- |
| `#/dasbor` kartu Produksi TBS dan keterangannya | `fmt(kg/1000)` → 0 desimal | `3.527 ton`, `639 ton` |
| `#/bulanan` baris *Produksi TBS (ton)* | `kgv = v => fmt(v/1000,1)` → 1 desimal | `638,9` |

Aplikasi sebelum perbaikan memakai `Intl.NumberFormat('id-ID')` tanpa batas desimal, sehingga tonase tampil
dengan jumlah desimal yang berbeda-beda per unit (gejala S2-03: `BN 638,95 ton · JM 231,728 ton · KP 3.527 ton`),
dan baris arus kas *Produksi TBS* menampilkan angka **kg** meski satuannya `ton` (SRS-30).

## Yang diharapkan dokumen

Backlog Sprint 2 S2-03 meminta **satu aturan desimal** untuk semua tonase di kartu dan tabel, dengan usul
"1 desimal di kartu, 0 desimal untuk ≥ 1.000 ton mengikuti mockup". Mockup sendiri belum seragam, sehingga
K-40 ("ikuti mockup") tidak dapat diterapkan apa adanya tanpa memilih salah satu layar.

## Usulan

1. Kode mengikuti aturan tunggal dari backlog, diterapkan lewat satu fungsi `formatTon()` di
   `apps/web/src/format.ts`: **1 desimal**, dan **tanpa desimal mulai 1.000 ton**
   (`3.527` · `639,0` · `231,7`). Aturan ini dipakai kartu Dasbor, keterangan per unit, dan baris
   *Produksi TBS (ton)* pada Ringkasan per bulan.
2. Arsitek menyeragamkan mockup `#/dasbor` dan `#/bulanan` ke aturan yang sama, lalu menyesuaikan PRD
   FR-LAP-01/07 bila perlu, agar tidak ada lagi dua aturan di dokumen acuan.

## Keputusan

<diisi arsitek/pemilik produk>
