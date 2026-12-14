# Deploy RKAP — SRS-01/22/35/36

## Rilis otomatis (CI/CD)

Tiga alur kerja GitHub Actions, mengikuti pola repositori `mcp-panen` dan `barumun-simanter`:

- **CI** (`.github/workflows/ci.yml`) — setiap PR dan setiap push ke `main`: `composer install`,
  `pint --test`, `phpunit`, uji `migrate → migrate:rollback → migrate`, `npm ci`, `lint`, `test`,
  dan `build` untuk `apps/web` dan `apps/mcp`, serta `docker compose config` untuk `infra/docker`.
- **CD** (`.github/workflows/deploy.yml`) — berjalan otomatis setelah CI di `main` lulus **bila
  variabel `CD_AKTIF=true`**, atau manual lewat **Actions → CD → Run workflow** (isi SHA bila ingin
  merilis commit tertentu). CD menolak SHA yang belum lulus CI.
- **Kembalikan rilis** (`.github/workflows/rollback.yml`) — manual: **Actions → Kembalikan rilis**.
  Kosongkan SHA untuk kembali ke rilis sebelumnya.

Skrip sisi server ada di repositori ini: [`rilis.sh`](rilis.sh), [`kembalikan.sh`](kembalikan.sh),
dan fungsi bersama [`umum.sh`](umum.sh). Workflow mengirimnya lewat `scp` setiap kali berjalan, jadi
skrip yang dipakai selalu sama dengan commit yang dirilis.

### Bentuk produksi saat ini

`https://rkap.barumun-plantation.com` berjalan di server bersama Barumun (`/var/www/rkap.barumun-plantation.com`):

| Bagian | Cara jalan |
| :--- | :--- |
| Web | nginx menyajikan `apps/web/dist` langsung dari folder deploy |
| API | kontainer `rkap-api` dari gambar `rkap-api:<sha>`, `127.0.0.1:18480`, jaringan `rkap-private`, konfigurasi dari `--env-file apps/api/.env` |
| Antrean & penjadwal | kontainer `rkap-api-worker` (`queue:work`) dan `rkap-api-scheduler` (`schedule:work`) dari gambar yang sama, tanpa port. Tanpa keduanya impor Excel mengendap di antrean tanpa pesan galat, ekspor tidak pernah jadi, notifikasi persetujuan tidak terkirim, dan sinkron referensi per jam (JOB-02) tidak jalan. Variabel `SERVICE_WORKER`/`SERVICE_SCHEDULER` hanya untuk unit systemd dan tidak dipakai di server bersama. |
| Basis data & cache | kontainer `rkap-db` (postgres:16) dan `rkap-redis` pada jaringan yang sama |
| Penyimpanan berkas | kontainer `rkap-minio` (volume `rkap-minio-data`, bucket `rkap`), hanya di jaringan `rkap-private` dan loopback host `59000`/`59001`. Dipakai impor Excel dan ekspor; tanpa ini unggahan gagal **diam-diam**, karena `Storage::put()` mengembalikan `false` alih-alih melempar galat. Seperti `rkap-db` dan `rkap-redis`, kontainer ini tidak dikelola skrip rilis. |

**Batas unggah impor Excel.** API menerima berkas hingga 10 MiB (`UnggahImporRequest`), dan gambar API
mengatur `upload_max_filesize=10M`/`post_max_size=12M`. Blok nginx `rkap.barumun-plantation.com` juga
wajib `client_max_body_size 12m;` — bawaan nginx 1 MB menolak workbook RKAP 2027 (1–5 MB) dengan HTTP 413
sebelum sampai ke API, dan layar Impor hanya menampilkan "Layanan RKAP tidak tersedia." (versi lama).

Gambar API dibangun dari [`apps/api/Dockerfile`](../../apps/api/Dockerfile) (PHP 8.4 + Apache).
**Build dilakukan di GitHub, bukan di server**: server hanya punya sisa RAM ±0,9 GB, dan PHP-nya 8.3
sedangkan RKAP butuh 8.4. Gambar dikirim lewat `docker save | ssh … docker load`, hasil build web
lewat `scp`, seperti `barumun-simanter`.

Alur CD di server: cadangan database dari kontainer `rkap-db` → kirim kode sebagai **git bundle**
lewat SSH (server tidak memegang kredensial GitHub) → `git reset --hard` ke commit rilis → pasang
`apps/web/dist` → jalankan ulang kontainer API pada gambar rilis → `php artisan migrate --force` di
dalam kontainer → `config/route/view:cache` → cek kesehatan → **kembali ke rilis sebelumnya bila cek
gagal**. Berkas `.env` di server tidak disentuh, dan rilis dibatalkan bila ada perubahan lokal pada
berkas yang dilacak git di folder deploy. Rilis aktif dan sebelumnya dicatat di
`${DEPLOY_DIR}/.rilis/`; tiga gambar, hasil build web, dan cadangan terakhir disimpan.

> **Pengembalian hanya mengembalikan kode.** Migrasi yang sudah berjalan tidak dibatalkan — rilis
> lama harus dapat berjalan di atas skema yang lebih baru (migrasi hanya bertambah). Bila skema
> benar-benar harus turun, pakai cadangan `${DEPLOY_DIR}/.rilis/sebelum-<sha>.sql.gz` (tiga terakhir
> disimpan) atau [runbook SRS-36](../backup/README.md).

Pengaturan di **Settings → Environments → production**:

| Nama | Jenis | Isi |
| :--- | :--- | :--- |
| `SSH_PRIVATE_KEY` | Secret | Isi kunci privat, tanpa passphrase. Untuk server bersama Barumun: isi `BPN.pem` apa adanya. Untuk server khusus: kunci deploy tersendiri, seperti `mcp-panen` / `mcp-pdo` / `barumun-simanter`. |
| `SSH_KNOWN_HOSTS` | Secret | Keluaran `ssh-keyscan 54.206.23.51`. |
| `SSH_HOST`, `SSH_USER` | Variable | `54.206.23.51` dan `ubuntu` untuk server bersama. |
| `DEPLOY_DIR` | Variable | Folder deploy (default `/var/www/rkap.barumun-plantation.com`). |
| `API_HEALTH_URL` | Variable | Cek API dari server; default `http://127.0.0.1:18480/api/v1/me` (sehat bila 200/401, diminta dengan `Accept: application/json`). |
| `MCP_HEALTH_URL` | Variable | URL `/healthz` server MCP RKAP di loopback. Kosong = dilewati (saat ini MCP RKAP belum berjalan di server). |
| `SITE_URL` | Variable | `https://rkap.barumun-plantation.com` untuk uji dari luar. Kosong = dilewati. |
| `SERVICE_WORKER`, `SERVICE_SCHEDULER`, `SERVICE_MCP` | Variable | Unit systemd yang di-`restart`. Kosong = dilewati (saat ini belum ada unit RKAP di server). |
| `LEWATI_CADANGAN` | Variable | `true` hanya bila server belum punya `pg_dump`; jangan dipakai di produksi. |
| `JARINGAN_TAMBAHAN` | Variable | Jaringan Docker lain yang disambungkan ke kontainer API setelah dijalankan, dipisah spasi. Di server bersama Barumun: `mcp-pdo_default mcp-panen_default mcp-pmo_default`. Tanpa ini kontainer API tidak dapat menjangkau server MCP, karena tiap server MCP hanya membuka port ke loopback host. |

Di `apps/api/.env` **server** (bukan di GitHub) ada dua pengaturan yang mudah terlewat dan keduanya
membuat rilis gagal bila salah:

| Kunci | Isi |
| :--- | :--- |
| `RKAP_TRUSTED_PROXIES` | **IP eksplisit** gateway **setiap** jaringan Docker yang terpasang pada kontainer API, dipisah koma. Dengan `JARINGAN_TAMBAHAN` terisi, Docker dapat meneruskan port yang dipublikasikan lewat gateway mana pun di antaranya — pernah terbukti berpindah dari `172.25.0.1` ke `172.24.0.1` begitu jaringan MCP disambungkan, dan API langsung menolak semua permintaan. Kumpulkan dengan `for n in $(docker inspect rkap-api --format '{{range $k,$v := .NetworkSettings.Networks}}{{$k}} {{end}}'); do docker network inspect $n --format '{{(index .IPAM.Config 0).Gateway}}'; done`. **Periksa ulang setelah salah satu server MCP di-deploy ulang**, karena jaringannya bisa lahir dengan subnet baru. Gateway jaringan `rkap-private` (`docker network inspect rkap-private --format '{{(index .IPAM.Config 0).Gateway}}'`). `config/keamanan.php` membuang nilai yang bukan IP, jadi CIDR seperti `172.25.0.0/16` sama saja dengan kosong — dan kosong berarti `KeamananTransport` (SRS-35) menolak semua permintaan dari nginx dengan `ERR-HTTP-403 Akses wajib melalui HTTPS`. |
| `AWS_ENDPOINT` | `http://rkap-minio:9000` — nama kontainer di jaringan `rkap-private`. Nilai `http://127.0.0.1:59000` dari `infra/docker/docker-compose.yml` hanya benar untuk pengembangan di satu mesin; dari dalam kontainer API, loopback menunjuk ke kontainer itu sendiri. `AWS_ACCESS_KEY_ID`/`AWS_SECRET_ACCESS_KEY` diisi kredensial root MinIO. |
| `MCP_PDO_URL`, `MCP_PANEN_URL`, `MCP_PMO_URL` | `http://mcp-pdo:8080/mcp`, `http://mcp-panen:8080/mcp`, `http://mcp-pmo:8080/mcp` — nama kontainer pada jaringan dari `JARINGAN_TAMBAHAN`. Port loopback host (18082/18084/18081) **tidak** dapat dipakai dari dalam kontainer. Kosong dengan `MCP_FAKE=false` membuat setiap layar yang memakai data lintas aplikasi gagal. |
| `MCP_PDO_TOKEN`, `MCP_PANEN_TOKEN`, `MCP_PMO_TOKEN` | Sama dengan `MCP_AUTH_TOKEN` pada `.env` masing-masing server MCP. |
| `DB_MIGRASI_USERNAME`, `DB_MIGRASI_PASSWORD` | Kredensial DDL terpisah untuk `php artisan migrate` (langkah 1 di bawah: role runtime sengaja tanpa izin DDL). Kosong = migrasi memakai `DB_USERNAME`, yang akan ditolak PostgreSQL dengan `permission denied for schema public` bila role itu memang tanpa DDL. |

Role migrasi tidak cukup hanya boleh `CREATE`: `ALTER TABLE` menuntut **kepemilikan**, jadi tabel
yang sudah ada harus dipindahkan kepemilikannya sekali saja. Di server bersama Barumun role itu
bernama `rkap_migrasi` (bukan superuser) dan disiapkan begini:

```sql
CREATE ROLE rkap_migrasi LOGIN PASSWORD '<acak>';
GRANT CREATE, USAGE ON SCHEMA public TO rkap_migrasi;
GRANT rkap TO rkap_migrasi;
-- pindahkan kepemilikan tabel dan sequence yang sudah ada ke rkap_migrasi
-- lalu kembalikan hak pakai ke role runtime:
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO rkap;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO rkap;
ALTER DEFAULT PRIVILEGES FOR ROLE rkap_migrasi IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO rkap;
ALTER DEFAULT PRIVILEGES FOR ROLE rkap_migrasi IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO rkap;
```

Di **Settings → Secrets and variables → Actions → Variables** tambahkan `CD_AKTIF=true` agar rilis
berjalan otomatis setiap CI di `main` lulus. Selama `CD_AKTIF` belum `true`, CD hanya bisa dijalankan
manual dan `main` tetap hijau.

Akun deploy perlu akses tulis ke folder deploy dan keanggotaan grup `docker`; `sudo -n systemctl
restart <unit>` hanya bila variabel `SERVICE_*` diisi. Server **tidak** perlu PHP, Composer, atau
Node — semuanya dibangun di GitHub.

### Catatan rilis pertama (5 Desember 2026)

Rilis otomatis pertama (`16cb0b1`) **gagal** dan menyingkap tiga hal yang kini sudah diperbaiki di
repositori ini. Keduanya patut diingat karena semuanya berasal dari perbedaan antara server yang
dirakit tangan dan gambar yang dibangun ulang dari repositori:

1. `apps/api/public/.htaccess` tidak pernah ada di repositori — kontainer asli mendapat aturan
   rewrite-nya dari sunting langsung saat berjalan. Tanpa itu Apache menjawab **404** untuk semua
   URL. Sekarang berkas itu ada di repositori dan `FallbackResource /index.php` ada di Dockerfile.
2. `RKAP_TRUSTED_PROXIES` kosong di `.env` server, sehingga semua permintaan ditolak **403**.
   Gambar lama tidak terkena karena membawa cache konfigurasi dari mesin pengembang.
3. Migrasi ditolak **`permission denied for schema public`** karena role runtime `rkap` memang tanpa
   izin DDL. Lihat `DB_MIGRASI_USERNAME` di atas.

Skrip rilis juga diperbaiki: kegagalan `migrate` dulu menghentikan `rilis.sh` lewat `set -e`
**sebelum** jalur pengembalian sempat jalan, sehingga produksi tertinggal pada rilis setengah jadi;
dan hasil build web yang sedang berjalan kini disimpan lebih dulu agar pengembalian punya bahan.

Percobaan kedua menyingkap dua hal lagi: cek kesehatan loopback selalu dijawab **403** karena
permintaannya bukan HTTPS (kini `cek_url` mengirim `X-Forwarded-Proto: https`, meniru nginx), dan
`view:cache` gagal karena gambar API tidak punya `resources/views` (kini dilewati bila folder itu
tidak ada). Keduanya sempat membuat jalur pengembalian ikut dinyatakan gagal.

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
