# Isu Arsitek — Penyegaran akses pengguna PDO

**Untuk**: Arsitek dan tim PDO · **Dari**: Tim RKAP
**Tanggal**: 2026-11-27
**Acuan**: SRS RKAP v1.0 SRS-05, JOB-03 · SRS PDO v1.0 PDO-API-01, PDO-MCP-04
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Ya — penyegaran otomatis sesi PDO

## Kondisi sekarang

PDO-API-01 hanya mengembalikan profil pemilik token PDO, tetapi SRS-05 melarang penyimpanan token tersebut setelah login. PDO-MCP-04 mendaftarkan jenis peran, bukan peran dan unit per pengguna.

## Yang diharapkan dokumen

JOB-03 memperbarui peran dan cakupan pengguna aktif tiap 60 menit tanpa menyimpan token PDO.

## Usulan

Sepakati kontrak penyegaran identitas per ID pengguna untuk akun layanan yang berwenang. Sementara, sesi nyata gagal tertutup setelah data akses berumur 60 menit dan pengguna masuk kembali. Mode fake menyegarkan akses dari seed.

## Keputusan

K-28: segarkan akses lewat PDO-API-08 atau minta login ulang setelah 60 menit.
