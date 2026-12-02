# Handover RKAP - Fase 3 (Mesin Hitung dan Penyusunan)

**Tanggal:** 2026-11-27. Acuan: PRD/SRS RKAP v1.0 dan mockup v0.1.

## Dikerjakan

- CALC-01..07: aritmetika desimal PHP, fasing lima metode dengan sisa terbesar, produksi, pendapatan, agregasi, HPP, dan P/L. HO hanya biaya.
- API-20..24/30/31: buka tahun dan draf, daftar unit, pohon dan rincian, CRUD, komentar, penguncian versi, validasi kesiapan dan kewajaran.
- API-25..29: biaya umum (15 kelompok, 76 item dari templat XLSX), produksi, RKB, dan proyek tanam ulang. Fixture PMO memuat 93 item dengan total Rp993.135.930. Volume/satuan atau jadwal yang tidak tersedia di mockup tidak dianggap data produksi.
- Web: daftar RKAP, pohon/rincian unit, RKB, grid biaya umum, produksi, serta WBD; baca nilai hasil API.

## Jalankan dan verifikasi

Ikuti README API/web. Terapkan migrasi baru. Untuk demo, gunakan AUTH_DRIVER=fake, MCP_FAKE=true, dan akun Manajer Keuangan untuk membuka tahun/draf. Masukkan fase TM terlebih dahulu lewat akun Manajer Kebun agar produksi per hektar memiliki basis luas. Gunakan fixture PMO untuk salin proyek. Mode nyata membutuhkan MCP_PMO_URL/TOKEN; integrasi live belum diuji.

- PHPUnit PostgreSQL 15: 53 tes, 854 asersi. Web: 15 tes, lint, build lulus.
- Chrome DevTools MCP: daftar RKAP, pohon KP, biaya umum, dan produksi dibuka melalui API demo. Alur tulis utama, termasuk WBD, diuji di API.
- SRS-12: 522 baris diuji dari kebutuhan tercatat dan kasus rumus khusus diuji dengan operand eksplisit. Lihat [isu ekstrak Excel](../issues/Isu_Arsitek_Uji_Acuan_Rumus_Excel.md).

## Batasan dan berikutnya

- Salin lintas tahun menyalin pohon biaya, bukan produksi/RKB/WBD. Perubahan produksi/RKB belum otomatis menghitung ulang baris yang sudah disimpan. Cocokkan ulang baris sebelum memakai nominal.
- Ambang kewajaran masih default 20%; konfigurasi Admin menunggu entitas pengaturan. Pemeriksaan galat impor menunggu Fase 4. Subkategori biaya umum yang belum dipetakan tetap harus dilengkapi untuk status siap.
- Fase 4: impor, histori produksi dari berkas, validasi dan laporan selisih workbook. Realisasi RKB MCP-12, persetujuan, dan pagu tetap fase lanjutan.
