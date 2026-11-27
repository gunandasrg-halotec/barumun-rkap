# API RKAP — Laravel 13 / PHP 8.4

Fondasi SRS-01/02/03 dan ENT-34; autentikasi Sanctum dan referensi PDO (API-01..06).

## Jalankan lokal

Mulai PostgreSQL, Redis, dan MinIO melalui [Docker Compose](../../infra/docker/README.md). Gunakan PHP 8.4 dengan `pdo_pgsql`, `mbstring`, dan ekstensi XML (`dom`, `simplexml`, `xml`, `xmlwriter`).

```sh
cd apps/api
composer install
cp .env.example .env
# Isi DB_PASSWORD dan kredensial AWS sesuai .env layanan lokal.
php artisan key:generate
php artisan migrate
# Untuk demo lokal, set AUTH_DRIVER=fake, MCP_FAKE=true, dan AUTH_FAKE_PASSWORD
# (12–72 byte) di .env, lalu jalankan:
php artisan rkap:seed-auth
php artisan rkap:seed-tahun-demo
php artisan serve --host=127.0.0.1 --port=8000
```

`GET /up` memeriksa proses Laravel. API domain memakai prefiks `/api/v1`. Galat teknis memakai amplop SRS-02 dengan kode sementara `ERR-HTTP-<status>`; kode domain tetap mengikuti SRS §12.

`App\Services\AuditLog::append()` mencatat audit dalam transaksi pemanggil. PostgreSQL menolak UPDATE, DELETE, dan TRUNCATE pada tabel `audit_log`. Kirim hanya field bisnis yang relevan, bukan kredensial atau token.

Akun demo: `admin@rkap.test`, `manajer.keuangan@rkap.test`, dan
`manajer.kebun@rkap.test` (cakupan BN dan JM). Mode PDO membutuhkan `PDO_URL`,
`MCP_PDO_URL`, dan `MCP_PDO_TOKEN`. Jangan simpan kredensial di Git.
Data dasar Panen memerlukan `MCP_PANEN_URL` dan `MCP_PANEN_TOKEN` di mode nyata.
Seeder tahun hanya untuk lingkungan lokal/tes; pembukaan tahun melalui API menyusul Fase 3.

Jalankan `php artisan schedule:work` di terminal lain untuk JOB-02/03 lokal.
Sesi PDO meminta login ulang setelah 60 menit sampai kontrak penyegaran tersedia.

## Verifikasi

Buat database PostgreSQL **terpisah** bernama `rkap_test` pada server lokal. Pengujian membuat dan menghapus tabel di database tersebut; jangan arahkan ke server produksi.

```sh
vendor/bin/pint --test
vendor/bin/phpunit
```

PHPUnit memakai `DB_HOST`, `DB_PORT`, `DB_USERNAME`, dan `DB_PASSWORD` dari lingkungan atau `.env`.
