# Deploy RKAP — SRS-01/22/35/36

## Rilis otomatis (CI/CD)

Dua alur kerja GitHub Actions, mengikuti pola repositori `mcp-panen`:

- **CI** (`.github/workflows/ci.yml`) — setiap PR dan setiap push ke `main`: `composer install`,
  `pint --test`, `phpunit`, uji `migrate → migrate:rollback → migrate`, lalu `npm ci`, `lint`, `test`,
  dan `build` untuk `apps/web` dan `apps/mcp`.
- **CD** (`.github/workflows/deploy.yml`) — berjalan otomatis setelah CI di `main` lulus, atau manual
  lewat **Actions → CD → Run workflow** (isi SHA bila ingin merilis commit tertentu). CD menolak SHA
  yang belum lulus CI.

Alur CD di server: cadangan database → kirim kode sebagai **git bundle** lewat SSH (server tidak
memegang kredensial GitHub) → `git reset --hard` ke commit rilis → `composer install --no-dev` dan
`npm ci && npm run build` untuk web dan MCP → `php artisan migrate --force` → `config/route/view:cache`
dan `systemctl restart` layanan → cek kesehatan → **kembali ke commit sebelumnya bila cek gagal**.
Berkas `.env` di server tidak disentuh, dan rilis dibatalkan bila ada perubahan lokal pada berkas
yang dilacak git di folder deploy.

> **Pengembalian otomatis hanya mengembalikan kode.** Migrasi yang sudah berjalan tidak dibatalkan.
> Bila skema perlu dikembalikan, pakai cadangan `${DEPLOY_DIR}/.rilis/sebelum-<sha>.sql.gz` atau
> [runbook SRS-36](../backup/README.md).

Pengaturan di **Settings → Secrets and variables → Actions**:

| Nama | Jenis | Isi |
| :--- | :--- | :--- |
| `SSH_PRIVATE_KEY` | Secret | Kunci privat akun deploy di server (tanpa passphrase). |
| `SSH_KNOWN_HOSTS` | Secret | Keluaran `ssh-keyscan <host>`. |
| `SSH_HOST`, `SSH_USER` | Variable | Alamat dan pengguna SSH server. |
| `DEPLOY_DIR` | Variable | Folder checkout di server (default `/var/www/rkap`). |
| `API_HEALTH_URL` | Variable | URL cek API, mis. `https://<domain-api>/api/v1/me` (sehat bila 200/401). Kosong = cek dilewati. |
| `MCP_HEALTH_URL` | Variable | URL `/healthz` server MCP di loopback. Kosong = cek dilewati. |
| `SERVICE_API`, `SERVICE_WORKER`, `SERVICE_SCHEDULER`, `SERVICE_MCP` | Variable | Unit systemd yang di-`restart`. Kosong = dilewati. |
| `LEWATI_CADANGAN` | Variable | `true` hanya bila server belum punya `pg_dump`; jangan dipakai di produksi. |

Selama `SSH_HOST` belum diisi, job CD **dilewati** (bukan gagal), sehingga `main` tetap hijau sebelum
server tersedia. Akun deploy perlu `sudo -n systemctl restart <unit>` tanpa kata sandi untuk unit di atas, dan akses
tulis ke folder deploy. Server wajib punya PHP 8.4, Node 22, Composer, dan klien PostgreSQL 15.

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
