# Isu Arsitek — Harga dan operand impor lama

**Untuk**: Arsitek · **Dari**: Tim RKAP\
**Tanggal**: 2026-11-27\
**Acuan**: BR-HRG-02/03, CALC-01, SRS-29, ERR-IMP-11, IS-14\
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Penyimpanan data yang bahan/satuan/operand atau pemetaan PDO belum dapat dibuktikan.

## Kondisi sekarang

Berkas lama tidak selalu memiliki kolom konversi, alokasi atau kode master. SRS tidak menetapkan ambang anomali harga khusus impor, fasing fallback, atau aturan pembaruan rincian versi lain ketika harga kebun naik. Beberapa item biaya umum belum punya pasangan PDO yang tepat.

## Yang diharapkan dokumen

Nominal dapat ditelusuri ke operand sah; harga termahal hanya diterapkan pada identitas dan satuan harga yang cocok, versi terkunci tetap utuh.

## Usulan

Tetapkan ambang anomali khusus bila berbeda dari ambang kewajaran 20%; validasi padanan harga per kemasan. Sementara gunakan 20% (atau pengaturan kewajaran jika tersedia), fasing rata untuk format lama tanpa fasing eksplisit, dan sesuaikan baris berharga master pada versi draf/dikembalikan saja. Pemetaan PDO yang tidak punya padanan aman dipilih penyusun, bukan ditebak. Pertahankan angka sumber di pratinjau untuk menjelaskan selisih.

## Keputusan

K-30: ambang kewajaran berasal dari pengaturan; harga diseragamkan hanya pada Draf/Dikembalikan.
