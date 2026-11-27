# Handover RKAP — Fase 1 (Autentikasi dan Referensi)

**Tanggal:** 2026-11-27. Acuan PRD v1.0, SRS RKAP/PDO v1.0, dan mockup v0.1. Fase 2 belum dimulai.

## Selesai

- **SRS-05, API-01..03, ENT-02:** login PDO melalui REST login dan whoami; token PDO tidak disimpan. Sanctum menyimpan token RKAP dalam bentuk hash, memperpanjang masa berlaku hingga 8 jam sejak aktivitas, dan mencabut token saat logout. Mode fake lokal/tes memakai akun seed.
- **SRS-06..08:** matriks peran, pembatasan unit menurut UUID dari PDO, Global Scope `unit_access` siap dipasang pada model berkolom `unit_id`, dan pemeriksaan larangan persetujuan sendiri. Endpoint persetujuan belum dibuat.
- **SRS-20/21, API-04..06, ENT-31, MCP-01..03:** Streamable HTTP dengan daftar putih tool PDO, fixture JSON, log panggilan tanpa rahasia, cache segar satu jam dan fallback `meta.sumber_basi`. Status integrasi hanya untuk Admin dan Manajer Keuangan.
- **JOB-02/03:** sinkronisasi cache berkala, penyegaran akses akun fake, dan pencabutan sesi PDO dengan identitas basi. Penandaan referensi hilang menunggu model pemilik snapshot.
- **Web:** login, profil dan cakupan, logout, halaman status terotorisasi; token browser hanya dalam memori. Layar anggaran tetap kosong.

## Jalankan dan verifikasi

1. Ikuti [README API](../../apps/api/README.md) dan [README web](../../apps/web/README.md). Untuk demo, set `AUTH_DRIVER=fake`, `MCP_FAKE=true`, dan kata sandi lokal di `AUTH_FAKE_PASSWORD`, lalu migrasi dan jalankan `php artisan rkap:seed-auth`.
2. Jalankan API di 8000 dan Vite di 5173. Masuk dengan `admin@rkap.test` untuk status, atau `manajer.kebun@rkap.test` untuk cakupan BN/JM. Jadwal lokal: `php artisan schedule:work`.
3. Pint dan PHPUnit di PostgreSQL 15 lulus (33 tes, 161 asersi); lint, build dan 7 tes web lulus. Chrome DevTools MCP memverifikasi login fake, profil Admin, status integrasi, dan logout. HTTP MCP/PDO nyata diuji dengan mock transport, belum dengan server sumber.

## Isu dan tindak lanjut

- [Penyegaran peran PDO](../issues/Isu_Arsitek_Penyegaran_Peran_PDO.md): sesi PDO meminta login ulang setelah 60 menit, bukan menyimpan token PDO. Penyegaran otomatis menunggu kontrak PDO.
- [Cakupan staf dan referensi unit](../issues/Isu_Arsitek_Cakupan_Staf_dan_Referensi_Unit.md): staf dibatasi sesuai PRD; skema `list_units` sementara dan perlu uji kontrak staging.
- Fase 2: master data, areal statemen, kalender, harga/norma/asumsi, MCP-05..07, dan penandaan referensi hilang saat model terkait tersedia. Fixture WBD menyusul fase yang menggunakannya.
