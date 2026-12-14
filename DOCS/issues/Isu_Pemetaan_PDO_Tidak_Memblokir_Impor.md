# Perubahan kode — pemetaan sub-kategori PDO tidak lagi memblokir impor (ERR-IMP-14)

**Tanggal**: 2026-12-15 · **Permintaan**: pemilik produk (uji impor RKAP TM KP 2027: 108 galat ERR-IMP-14)
**Acuan**: SRS RKAP `ERR-IMP-14`, FR-IMP-05, FR-PDO-06 (K-39), SRS-33

Impor hanya memeriksa kelengkapan data. Pemetaan sub-kategori PDO dibutuhkan untuk integrasi PDO, tetapi
penyusun yang mengimpor belum tentu mengenalnya. Maka `PengolahanImpor::pratinjau` tidak lagi membuat temuan
`ERR-IMP-14`; baris tanpa pemetaan tersimpan dengan `subkategori_ref` kosong (kolom nullable). Pemetaan dilengkapi
di menu *Pemetaan Sub-kategori PDO*, dan `ValidasiRkap` (SRS-33) tetap menahan pengajuan selama masih ada baris kosong.

**Perlu disesuaikan arsitek**: SRS §12 baris ERR-IMP-14 (galat → tidak lagi dipakai saat impor) dan SRS-33/FR-IMP-05;
mockup layar Impor.

## Tambahan: pemetaan pada versi draf (2026-12-15)

Menu *Pemetaan Sub-kategori PDO* kini punya tab **Draft RKAP (per kebun)**: baris dikelompokkan per pusat biaya
(TM, TBM, dst), dipilih lalu dipetakan massal (API `GET/PUT /pemetaan/draf`, aksi `pemetaan-draf`). Menu hanya terlihat
dan dapat dipakai **Manajer Keuangan dan Staff Keuangan**. Tab *Versi Berlaku* (FR-PDO-06, K-39) tetap hanya untuk
Manajer Keuangan. Perlu disesuaikan arsitek: mockup menu pemetaan, PRD FR-PDO-06/FR-IMP-05, SRS (API baru, ERR-PMT-04).
