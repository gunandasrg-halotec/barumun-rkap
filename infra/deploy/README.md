# Deploy RKAP — SRS-01/22/35/36

## Siapkan

1. Gunakan PHP 8.4, Node 22, PostgreSQL 15, Redis, dan bucket S3 privat (blokir akses publik).
   Buat role runtime database khusus RKAP, tanpa superuser atau izin DDL; pisahkan kredensial migrasi bila infrastruktur mendukungnya.
2. Pasang dependensi berdasarkan lockfile. Rilis API harus menyertakan templat XLSX biaya umum dari `DOCS/data/`.
   Jalankan `php artisan migrate --force` setelah cadangan terverifikasi. Bangun web dengan `npm ci && npm run build`,
   lalu sajikan `apps/web/dist`. Bangun MCP dengan `npm ci && npm run build` di `apps/mcp`.
3. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain-api>`, `AUTH_DRIVER=pdo`,
   `MCP_FAKE=false`, `FILESYSTEM_DISK=s3`, `CACHE_STORE=redis`, dan `QUEUE_CONNECTION=redis`.
   Isi rahasia di environment layanan, bukan repo atau konfigurasi build web.
4. Pada reverse proxy, redirect HTTP publik ke HTTPS. Izinkan API publik hanya dari listener TLS;
   **jangan rute** `/api/v1/internal/*` ke listener publik. Arahkan `RKAP_API_URL` MCP ke listener HTTPS privat yang hanya menerima koneksi dari server MCP.
   Atur `RKAP_TRUSTED_PROXIES` ke alamat proxy yang benar dan ganti header forwarded dari klien,
   jangan percaya nilai kiriman klien. Jika lintas origin, set `RKAP_WEB_ORIGIN` ke origin HTTPS web yang tepat.
   Jika satu origin, rute `/api/` dari domain web ke API dan biarkan CORS kosong.
5. Jalankan worker `php artisan queue:work redis --timeout=60` dengan supervisor serta satu scheduler
   `php artisan schedule:work`. Jalankan `npm start` MCP di loopback; proxy TLS hanya untuk `/mcp` dan opsional
   `/healthz`. Gunakan token unik per klien dan `RKAP_INTERNAL_TOKEN` terpisah untuk koneksi MCP ke API.
6. Jalankan [runbook cadangan](../backup/README.md) untuk backup harian dan PITR. Terapkan lifecycle S3 terpisah
   untuk ekspor setelah masa unduh, tanpa menghapus berkas sumber impor yang diperlukan audit.

## Gerbang rilis staging

- Uji login, cakupan unit, HTTPS, CORS, dan unduh impor/ekspor privat dengan akun staging terpisah.
- Uji status antrean, kegagalan sumber MCP, riwayat audit, dan tidak bocornya versi draf lewat MCP.
- Jalankan uji kontrak SRS-50 dengan manifest disetujui pemilik tool. Verifikasi restore di instance terisolasi.
- Untuk UAT, gunakan checklist SRS-51 dan handover Fase 7. Jangan anggap fixture lokal sebagai bukti staging.
