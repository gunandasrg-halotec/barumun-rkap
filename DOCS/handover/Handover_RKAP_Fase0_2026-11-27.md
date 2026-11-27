# Handover RKAP — Fase 0 (Fondasi)

**Tanggal:** 2026-11-27
**Acuan:** PRD v1.0, SRS RKAP v1.0, mockup v0.1, dan panduan pengembangan. Fase 1–7 tidak termasuk.

## Selesai

| Cakupan | Implementasi |
| --- | --- |
| SRS-01 / NFR-01 | Laravel 13/PHP 8.4 dengan dependensi Sanctum, Redis, S3; React 19/Vite/TypeScript/Tailwind; TypeScript MCP; Docker Compose dev; GitHub Actions. |
| SRS-02 / ENT-34 / NFR-04 | Amplop JSON sukses/galat API dan `AuditLog::append()`; tabel audit PostgreSQL menolak UPDATE, DELETE, dan TRUNCATE. Belum ada operasi bisnis yang memanggil audit. |
| SRS-03 / NFR-05 | Batas `App\Domain\Hitung` disiapkan; tidak ada perhitungan anggaran di web. CALC-* belum diimplementasikan. |
| SRS-04 / NFR-02/08/09 | Layout mockup dengan sidebar, header, pilihan tahun dan peran pratinjau, toggle kode PRD, dan pembantu format `id-ID`. Navigasi membuka kerangka kosong; label PRD adalah acuan layar, bukan klaim fitur selesai. |
| SRS-22 (fondasi) | MCP Streamable HTTP lokal dengan `/healthz` dan Bearer token; daftar tool masih kosong. |

Tidak menyalin data mockup/Excel atau mengakses sistem sumber. Dokumen acuan tidak diubah.

## Jalankan dan uji

1. Ikuti [README infrastruktur](../../infra/docker/README.md), isi `infra/docker/.env` lokal, lalu jalankan `docker compose up -d --wait` dari `infra/docker`.
2. Ikuti [README API](../../apps/api/README.md) untuk konfigurasi, migrasi, server dan pengujian di database terpisah `rkap_test`. Cek `GET /up` untuk kesehatan proses.
3. Di `apps/web`: `npm ci`, `npm run dev`; buka `http://127.0.0.1:5173`. Uji: `npm run lint && npm test && npm run build`.
4. Di `apps/mcp`: `npm ci && npm run lint && npm test` (termasuk build); `npm start`. Cek `curl -fsS http://127.0.0.1:3001/healthz`. Isi token lokal untuk menggunakan `/mcp`.

## Bukti verifikasi

- Compose berhasil start: PostgreSQL 15.20, Redis `PONG`, MinIO readiness HTTP 200.
- API: Pint lulus; PHPUnit di PostgreSQL 15 lulus (11 tes, 29 asersi), termasuk galat API, append-only dan rollback migrasi.
- Web: lint, 3 tes, build lulus. Chrome DevTools MCP: acuan Peta Layar ↔ PRD dibuka, lalu shell diverifikasi pada desktop dan 768 px. Navigasi Persetujuan, perubahan tahun/peran, toggle kode PRD, dan tidak ada galat/peringatan konsol.
- MCP: lint, build, dan tes kesehatan/handshake/otorisasi lulus.
- Workflow CI lolos `actionlint`; belum dijalankan di GitHub Actions. Tidak ada push.

## Isu terbuka

- [Kode galat HTTP umum](../issues/Isu_Arsitek_Kontrak_Galat_HTTP_Umum.md): fallback sementara `ERR-HTTP-<status>` untuk galat tanpa kode domain.
- [Acuan dan fasing mockup](../issues/Isu_Arsitek_Acuan_dan_Fasing_Mockup.md): pakai baseline PRD v1.0; algoritma contoh mockup tidak dipakai.

## Belum dikerjakan

- Fase 1: login PDO/fake, penerbitan token Sanctum, peran dan cakupan unit, referensi MCP nyata/fake, status integrasi, cache, dan JOB-02/03.
- Fase 2–7: data dasar, mesin hitung, penyusunan, impor, persetujuan, pagu/tool domain MCP, laporan, ekspor, dan pengerasan/deploy AWS.
