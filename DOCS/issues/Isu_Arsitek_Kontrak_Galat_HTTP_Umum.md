# Isu Arsitek — Kode galat HTTP umum

**Untuk**: Arsitek · **Dari**: Tim RKAP
**Tanggal**: 2026-11-27
**Acuan**: SRS v1.0 §2.1 (`SRS-02`), §8, §12
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Tidak — fondasi Fase 0

## Kondisi sekarang
Tabel kode hanya mencakup galat domain. Galat HTTP umum seperti rute tidak
ditemukan, validasi format, dan kegagalan internal tidak memiliki kode baku.

## Yang diharapkan dokumen
Semua respons galat memakai amplop `{success:false,error:{code,message,details}}`
(SRS-02). Kode galat domain harus tetap persis seperti tabel SRS.

## Usulan
Sahkan kode galat HTTP umum. Sementara, gunakan `ERR-HTTP-<status>` untuk galat
framework yang tidak memiliki kode domain, tanpa bocoran detail internal.

## Keputusan

K-28: galat teknis memakai ERR-HTTP-<status>.
