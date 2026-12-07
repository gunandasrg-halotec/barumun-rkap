# Isu Arsitek — unit ternak belum punya jalur impor Excel, padahal S2-23 mencakup berkas Ternak KP

**Untuk** : Arsitek / Pemilik produk · **Dari** : Claude Code (persiapan S2-23)
**Tanggal** : 2026-12-08
**Acuan** : Backlog Sprint 2 §S2-23 (tabel cakupan berkas) · SRS `SRS-09`, `API-40`, `ERR-HTTP-422` ·
`K-41` (unit ternak) · Handover Sprint 2 §3C
**Status** : Terbuka
**Memblokir** : Ya — S2-23 untuk unit **KP-Ternak** (Rp 257.680.000)

## Kondisi sekarang

`AlurImpor::unggah` menolak unggahan templat teknis untuk unit berjenis selain `kebun` (422). Sejak S2-24
(`K-41`) hanya templat **`biaya_umum`** yang diterima unit ternak; templat kebun lainnya tetap ditolak:

```php
// apps/api/app/Services/AlurImpor.php:40-43
// S2-24, K-41: templat Gaji & Biaya Umum juga berlaku untuk unit ternak;
// templat kebun lainnya tetap hanya untuk unit kebun (SRS-09).
… || ($jenis === 'biaya_umum' && $konteks->jenis === 'ternak'), 422);
```

`rkap:impor-data-sumber` karena itu melewati berkasnya dengan alasan yang disebutkan, bukan gagal diam-diam.
Diverifikasi dengan dry run lokal pada `main` (`59e18b7`), 8 Des 2026:

```
Unit KP-TERNAK berjenis ternak; impor Excel hanya untuk unit kebun.
Dilewati: RKAP ternak KP Tahun  2027 (1).xlsx
```

Jadi dari 11 berkas di `ImporDataSumber::PETA`, **10 dapat diimpor dan 1 tidak** — justru satu-satunya
berkas unit ternak.

## Yang diharapkan dokumen

Backlog Sprint 2 §S2-23, tabel cakupan berkas:

| Unit | Berkas |
| :--- | :--- |
| KP-Ternak | Ternak KP (1) |

Langkah 5 story yang sama juga meminta **Validasi unit** dijalankan untuk `KP-Ternak`. Handover Sprint 2 §3C
mencantumkan `KP-Ternak · TRN · Rp 257.680.000` di tabel rekonsiliasi yang akan disetujui sebelum impor.
Ketiganya mengandaikan berkas ternak dapat diimpor.

## Usulan

Tiga pilihan, berurutan dari yang paling murah:

1. **Keluarkan berkas ternak dari cakupan S2-23** dan isi `TRN` lewat form (pohon anggaran KP-Ternak).
   10 baris saja menurut parser — paling cepat, tetapi angkanya diketik ulang dari Excel tanpa jejak impor
   dan tanpa rekonsiliasi otomatis. Baris `KP-Ternak` dikeluarkan dari tabel rekonsiliasi §3C.
2. **Izinkan templat teknis ternak pada unit ternak** — satu baris syarat di `AlurImpor::unggah`, bila
   parser `excel_kebun_2027` memang membaca lembar Ternak KP dengan benar (angkanya sudah cocok dengan Excel
   menurut uji acuan `ParserExcelTest`, jadi kemungkinan besar ya). Perlu story kecil + uji; pusat biaya
   tujuannya `TRN`, bukan pusat biaya kebun.
3. **Templat ternak tersendiri** bila lembar ternak akan berkembang berbeda dari lembar kebun. Paling mahal;
   hanya masuk akal bila unit ternak akan punya struktur baris sendiri.

Pilihan (2) yang paling sesuai dengan tujuan S2-23 ("data awal lengkap dan cocok dengan Excel untuk semua
unit yang berkasnya tersedia"), tetapi menambah cakupan sprint, jadi keputusannya milik pemilik produk.

## Keputusan

_belum diisi_
