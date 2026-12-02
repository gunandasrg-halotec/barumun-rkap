# Handover RKAP — Fase 6 (Laporan, ekspor, dan realisasi)

**Tanggal:** 2026-11-27. Acuan: PRD/SRS RKAP v1.0 dan mockup v0.1.

## Selesai

- API-60..64, SRS-30/31: dasbor menurut versi Berlaku, serapan PDO, rencana vs realisasi produksi, arus kas dengan 12 kolom kelompok Anggaran/Realisasi/Selisih, filter Semua/Kebun/HO, rincian unit, dan konsolidasi pusat/kategori/sub-kategori. HO hanya biaya. Angka yang belum tersedia tetap kosong; PDO tanpa pusat unik masuk baris belum terpetakan, bukan dialokasikan dengan tebakan.
- MCP-04, ENT-30, JOB-06: agregat PDO melalui MCP bernama, fallback snapshot dengan waktu sumber, penutupan otomatis tanggal 10, dan buka ulang oleh Manajer Keuangan dengan alasan dan audit. Pilih `RKAP_RPL_SUMBER_REALISASI=pmo|pdo`; default `pmo` mengecualikan pengendali proyek dari jumlah PDO.
- API-65, SRS-32, JOB-04: XLSX/PDF RKAP per unit dan arus kas; proses antrean, status, penyimpanan privat, unduh bertanda tangan 24 jam khusus pemohon dengan cakupan yang sama. Ekspor memakai data perhitungan API, bukan hitung ulang di browser.

## Jalankan

- API: PHP 8.4, `composer install`, `php artisan migrate`, `php artisan queue:work redis --timeout=60`, `php artisan schedule:work`. Atur disk S3 privat dan kredensial environment; rekomendasi kebijakan retensi objek untuk prefiks `ekspor/`.
- Web: `npm run dev` di `apps/web`. Setelah ada versi Disahkan, buka Dasbor, Serapan, Produksi, atau Anggaran & Realisasi. Untuk menguji PDO lokal, gunakan `MCP_FAKE=true` dan tahun/bulan lampau dengan fixture.

## Verifikasi

- PHP 8.4/PostgreSQL 15: 74 tes, 1.715 asersi, Pint lulus. Web: 27 tes, lint dan build lulus.
- Uji API mencakup pembatasan unit, HO tanpa pendapatan, serapan dan selisih, snapshot basi/final, serta ekspor XLSX/PDF dan kedaluwarsa tautan. PDF sintetis dirender dan diperiksa dengan Poppler.
- Chrome DevTools MCP: dasbor, konsolidasi, arus kas Semua/HO, dan pembuatan XLSX HO hingga tombol unduh tersedia.

## Belum selesai

- MCP-08/09 Panen dan MCP-11 PMO belum membaca data langsung: skema live belum terverifikasi. MCP-13/14 Mekari menunggu pemetaan IS-11/12. Akibatnya produksi aktual, pendapatan SP/transfer, arus kas aktual, dan biaya luar PDO/proyek default PMO belum lengkap. Total biaya yang tampil hanya cakupan data yang tersedia.
- S3 nyata, MCP eksternal produksi, dan uji penerimaan dengan data riil belum diuji. Lihat [isu kontrak](../issues/Isu_Arsitek_Kontrak_Realisasi_dan_Ekspor.md).
- Fase 7 belum dimulai.
