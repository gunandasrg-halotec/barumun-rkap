# Isu Arsitek — Cakupan staf dan kontrak referensi unit

**Untuk**: Arsitek dan tim PDO · **Dari**: Tim RKAP
**Tanggal**: 2026-11-27
**Acuan**: PRD v1.0 §4 · SRS RKAP v1.0 SRS-06/07/21, MCP-01 · SRS PDO PDO-API-02
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Tidak — pengujian lokal dengan fixture

## Kondisi sekarang

PRD membatasi staf keuangan/purchasing sesuai cakupan unit PDO, sementara SRS-06 menyebut semua unit. SRS-21 juga tidak mendefinisikan bentuk jawaban MCP-01.

## Usulan

Terapkan pembatasan unit dari PRD sampai ada keputusan pemilik produk. Untuk MCP-01, fixture mengikuti bentuk unit PDO-API-02 (`id`, `code`, `name`, `is_active`); konfirmasi respons yang sebenarnya sebelum mengaktifkan mode nyata di staging (SRS-50).

## Keputusan

K-28: STAFF_KEUANGAN dan STAFF_PURCHASING membaca semua unit.
