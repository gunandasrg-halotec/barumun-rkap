# Handover RKAP — Fase 2 (Data Dasar)

**Tanggal:** 2026-11-27. Acuan: PRD dan SRS RKAP v1.0, mockup v0.1.

## Selesai

- **ENT-09..14, API-12/13/14/16:** master kegiatan, bahan, satuan, harga dan riwayat per kebun, norma/dosis, dan asumsi. Harga TBS satu angka per kebun/tahun; tarif upah Panen hanya dibaca. Perubahan diaudit; JOB-02 menandai referensi PDO yang hilang dari data segar.
- **ENT-15/16, API-10/11/15:** areal statemen, luas non-tanaman, penyalinan fase dari tahun sebelumnya, dan kalender kerja. API memeriksa peran, unit, serta validitas blok dan menolak penyimpanan dari referensi basi. Mesin kalender tidak mengurangi hari Minggu dua kali apabila juga hari libur.
- **MCP-05..07:** blok, hari libur, dan tarif pekerjaan Panen via MCP dengan daftar putih, validasi, cache, fixture sintetis, dan status integrasi.
- **Web:** layar Areal, Harga, Kegiatan/Bahan/Satuan/Norma, dan Kalender/Asumsi terhubung ke API; layar anggaran tetap menunggu fase berikutnya.

## Jalankan dan verifikasi

Ikuti [README API](../../apps/api/README.md) dan [README web](../../apps/web/README.md). Untuk demo, gunakan AUTH_DRIVER=fake dan MCP_FAKE=true. Setelah migrasi, jalankan `php artisan rkap:seed-auth` dan `php artisan rkap:seed-tahun-demo`. Admin mengisi master; Manajer Kebun mengisi areal/norma unitnya; Manajer Keuangan mengisi harga/asumsi.

- PHPUnit PostgreSQL 15: 44 tes, 251 asersi. Web: 11 tes, lint dan build lulus.
- Chrome DevTools MCP: login demo Manajer Kebun dan empat layar dibuka terhadap API lokal.
- Belum uji kontrak PDO/Panen nyata atau jalankan GitHub Actions.

## Belum dikerjakan

- [Isu kontrak data dasar](../issues/Isu_Arsitek_Kontrak_Data_Dasar.md): validasi payload di staging; ancak panen dan promosi fase otomatis tidak diasumsikan. Luas/pokok hanya snapshot ENT-15, bukan master.
- Fase 3: API pembukaan tahun, versi dan penyusunan anggaran, perhitungan anggaran, validasi kesiapan (termasuk blok hilang) dan proyek WBD. Seeder ENT-01 hanya untuk demo, bukan alur produksi.
