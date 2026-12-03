# Isu Arsitek - Ekstrak Excel tidak memuat semua operand rumus baku

**Untuk:** Arsitek / tim RKAP
**Tanggal:** 2026-11-27
**Acuan:** SRS-12, CALC-01, SRS-29, BR-HRG-03
**Status: Diputuskan (K-28–K-34)**

## Kondisi sekarang

CSV berisi 673 baris termasuk header kelompok dan baris tidak lengkap. Sebanyak 522 baris menyediakan kebutuhan, tarif, dan total numerik; 14 di antaranya berbeda antara total Excel dan kebutuhan x tarif x rotasi (bila kosong diasumsikan 1) setelah dibulatkan ke dua desimal. CSV tidak menyimpan konversi, faktor alokasi, atau identitas master bahan yang telah dikonfirmasi. Misalnya Rock Phosphate muncul sebagai Dolomit pada BN/JM.

## Perlakuan sementara

Regresi Fase 3 memeriksa 522 baris dari checkpoint kebutuhan dan menguji kasus khusus dengan operand eksplisit. Ini bukan validasi impor penuh atau bukti bahwa nominal Excel benar. Pemetaan per workbook dan laporan selisih tetap pekerjaan Fase 4; konfirmasi identitas bahan sebelum impor.

## Keputusan

K-30: gunakan checkpoint kebutuhan; 14 selisih Excel memerlukan konfirmasi tim Barumun.
