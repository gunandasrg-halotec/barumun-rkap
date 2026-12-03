# Handover penyelarasan RKAP — 3 Desember 2026

Status: implementasi dan verifikasi otomatis lokal. Bukan hasil uji penerimaan pengguna atau izin deploy.

| Tugas | Perubahan dan acuan |
|---|---|
| KD-01/02/03 | Snapshot realisasi Panen dan PMO, rekonsiliasi biaya, tampilan realisasi RKB (SRS-21/30, API-62, FR-RKP-07). |
| KD-04/14 | Pengaturan berizin dan diaudit, ambang kewajaran termasuk impor (ENT-33, SRS-29a/34). |
| KD-05 | Pemetaan akun dan mutasi pendapatan per unit (ENT-32, MCP-13). |
| KD-06/07/08 | Daftar tahun, cakupan staf, penyegaran akses PDO atau login ulang (API-07, SRS-05/06). |
| KD-09/10/11 | Dasbor berlabel Draf sesuai peran, fasing WBD dan perbandingan lintas tahun (API-60, CALC-05/08/09). |
| KD-12 | Areal hanya pembanding, histori produksi serta rencana/RKB disimpan dalam transaksi setelah konfirmasi (FR-IMP-08, SRS-29a). |
| KD-13/16 | Penutupan kembali periode manual, filter unit pada laporan dan ekspor (API-63/69, SRS-30). |
| KD-15 | Rujukan endpoint/galat dan penutupan isu keputusan (NFR-09, K-28..34). |

## Reproduksi

- API: PHP 8.4, ekstensi sesuai README API, PostgreSQL 15+ lokal dengan DB khusus **rkap_test**. Di apps/api: composer install, vendor/bin/pint --test, vendor/bin/phpunit. Hasil: 93 tes, 1.855 assertion.
- Web: Node 22, di apps/web: npm ci, npm run lint, npm test, npm run build. 35 tes lulus.
- MCP RKAP: di apps/mcp: npm ci, npm run lint, npm test (termasuk build). 3 tes lulus.
- Sebelum uji aplikasi staging: lakukan migrasi RKAP, jalankan worker dan scheduler sesuai README. Uji buka/konfirmasi/tutup periode di data staging, bukan produksi.

## Integrasi dan batas verifikasi

- Fixture sintetis di apps/api/tests/Fixtures/mcp untuk PDO (unit, kebun, subkategori, budget_usage), Panen (master, produksi, harga, pemeliharaan), PMO (WBD, biaya bulanan, pembanding), dan Mekari (accounts_list, general ledger). Tidak membuktikan akses atau nominal live.
- PR server: [PDO](https://github.com/gunandasrg-halotec/mcp-pdo/pull/1), [Panen](https://github.com/gunandasrg-halotec/mcp-panen/pull/1), [PMO](https://github.com/gunandasrg-halotec/mcp-pmo/pull/1). Server belum di-deploy. PDO memerlukan endpoint integration REST yang sesuai dan akun baca. Set PDO_INTEGRASI_RKAP_TOKEN hanya saat PDO-API-08 tersedia; tanpa itu sesi basi meminta login ulang.
- Staging: nonaktifkan MCP_FAKE, pasang URL/token server melalui secret manager, verifikasi kontrak dan nominal BN/JM, termasuk pemetaan akun. Konektor Mekari merespons HTTP 401; mutasi live belum terverifikasi.
- Pekerjaan aplikasi sumber dan koreksi data produksi PMO-F-01..03 dan PNN-INT-01..02 bukan perubahan tool server. Konfirmasi tim sumber sebelum UAT. Tidak ada data produksi yang diubah.
- Fasing item tanpa jadwal menggunakan jadwal aktif paling awal proyek; jika semua kosong, Januari. Validasi asumsi ini saat UAT. Audit dependensi server Panen masih melaporkan temuan keamanan; tinjau sebelum deploy.
