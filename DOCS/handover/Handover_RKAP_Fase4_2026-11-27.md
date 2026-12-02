# Handover RKAP — Fase 4 (Impor Excel)

**Tanggal:** 2026-11-27. Acuan: PRD/SRS RKAP v1.0, mockup v0.1, panduan Fase 4.

## Selesai

- FR-IMP-01..07, API-40..44: templat XLSX, unggah privat dengan hash sumber, status antrean, pratinjau pusat/kelompok/baris, koreksi bahan/sub-kategori PDO, konfirmasi temuan, simpan, riwayat, dan batal. SRS-07/11 menjaga cakupan unit dan kunci versi.
- ENT-24..26, JOB-01: batch, data mentah dan pemetaan, temuan, kegagalan antrean, serta jejak audit. Batch gagal/masih diproses memblokir kesiapan unit (SRS-33) sampai dikoreksi atau dibatalkan.
- SRS-27..29: parser templat baku, 11 workbook lama, biaya umum 15 kelompok/76 item. Data dihitung ulang di mesin PHP; angka Excel hanya pembanding. Penyeragaman per kebun menggunakan kode bahan dan satuan; Dolomit Rp147.500 BN/JM tidak ikut maksimum sebelum identitas dikoreksi. Reimpor mengganti baris impor pusat biaya yang sama, bukan baris manual.
- Histori produksi eksplisit dipisahkan dari rencana/estimasi; areal/rencana lama tampil sebagai referensi. Aplikasi tidak menulis ke PDO atau Panen.

## Jalankan

- API: PHP 8.4 + ekstensi `pdo_pgsql`, `gd`, `zip`, dan XML; `composer install`, `php artisan migrate`. Untuk batas aplikasi 10 MiB, atur `upload_max_filesize=10M`, `post_max_size=12M`, dan batas reverse proxy yang sesuai.
- Jalankan `php artisan queue:work redis --timeout=60` dengan disk S3 privat, kredensial dari environment, dan bucket yang bisa diakses API/worker. Sertakan berkas templat biaya umum kanonik dari `DOCS/data/` di deploy. Lokal bisa memakai `FILESYSTEM_DISK=local`, `MCP_FAKE=true`, `AUTH_DRIVER=fake`; buka versi draf sebelum impor.
- Web: `npm run dev` di `apps/web`, buka menu **Impor Excel**; siapkan master satuan, kegiatan, bahan, dan daftar sub-kategori PDO aktif sebelum migrasi.

## Verifikasi

- PHP 8.4 + PostgreSQL 15: 61 tes/1.508 asersi. Pint bersih. Web: 18 tes, lint, build lulus.
- Semua 11 workbook + templat biaya umum berjalan sampai pratinjau via API lokal, sekitar 0,12–1,30 detik per berkas (antrean sinkron, disk lokal, MCP fake). Hasil ini bukan pengukuran produksi/SLA Redis + S3. Uji Redis 7 terpisah: unggah ternak → antre → validasi (10 baris).
- Chrome lokal: unduh templat dan alur TM dari unggah, blokir, koreksi, konfirmasi hingga tersimpan dalam PostgreSQL terisolasi. Chrome DevTools MCP gagal tersambung; pakai Playwright + Google Chrome.

## Belum selesai / perlu keputusan

- Pratinjau 12 berkas bukan berarti 12 berkas berhasil disimpan. Master satuan/bahan/kegiatan dan pemetaan PDO riil perlu dilengkapi; workbook JM produksi tidak berisi histori aktual eksplisit yang aman disimpan. Selesaikan temuan per baris; jangan pakai hasil lokal sebagai anggaran final.
- Areal/RKB dan rencana produksi belum disimpan lewat impor; histori aktual eksplisit bisa disimpan. Traksi, investasi, dan HO tidak ditawarkan sesuai IS-08. Lihat [kontrak impor](../issues/Isu_Arsitek_Kontrak_Impor_Excel.md) dan [harga/operand](../issues/Isu_Arsitek_Harga_Dan_Operand_Impor.md).
- S3 nyata dan UAT migrasi penuh dengan master/MCP produksi belum diuji. Fase 5 (persetujuan, versi berlaku, pagu) tidak dikerjakan.
