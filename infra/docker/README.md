# Infrastruktur pengembangan (SRS-01)

Dari folder ini: `cp .env.example .env`, isi kredensial lokal (pengguna MinIO minimal 3 karakter,
kata sandi minimal 8 karakter), lalu jalankan `docker compose up -d --wait`.

| Layanan | Alamat default |
| --- | --- |
| PostgreSQL (database dan pengguna `rkap`) | `127.0.0.1:55432` |
| Redis | `127.0.0.1:56379` |
| API S3 MinIO | `http://127.0.0.1:59000` |
| Konsol MinIO | `http://127.0.0.1:59001` |

Uji kesiapan MinIO: `curl -fsS http://127.0.0.1:59000/minio/health/ready`.
Jalankan API, web, dan MCP dengan README masing-masing. Samakan kredensial dan port API dengan
infrastruktur lokal. Bucket impor/ekspor belum dipakai di Fase 0.

Hentikan: `docker compose down` (data PostgreSQL dan MinIO tetap ada).
Konfigurasi ini hanya untuk dev lokal, bukan deployment AWS.
Cadangan AWS dan drill PITR: [runbook SRS-36](../backup/README.md).
