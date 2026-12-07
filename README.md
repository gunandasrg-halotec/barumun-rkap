# barumun-rkap — Aplikasi RKAP PT Barumun Palma Nauli

Aplikasi web untuk menyusun, menyetujui, dan mengendalikan RKAP (Rencana Kerja dan Anggaran Perusahaan) kebun,
terintegrasi dengan aplikasi PDO, Aplikasi Panen, PMO, dan Mekari Jurnal lewat MCP.

```
barumun-rkap/
├── DOCS/              Dokumen lintas tim — sumber kebenaran (mulai dari DOCS/CURRENT.md)
├── apps/
│   ├── api/           Backend Laravel 13 / PHP 8.4
│   ├── web/           Frontend React 19 + Vite + TypeScript + Tailwind
│   └── mcp/           MCP server `barumun-rkap` (TypeScript)
├── infra/docker/      docker-compose pengembangan & deploy
├── .github/workflows/ CI
└── AGENTS.md          Aturan untuk agen pengkodean
```

| Dokumen | Berkas |
| :--- | :--- |
| Versi berlaku | `DOCS/CURRENT.md` |
| PRD v1.0 | `DOCS/product/PRD_Barumun_RKAP_v1.0.md` |
| SRS RKAP v1.0 | `DOCS/specs/SRS_Barumun_RKAP_v1.0.md` |
| SRS Penyempurnaan PDO v1.0 | `DOCS/specs/SRS_Penyempurnaan_PDO_v1.0.md` (dikerjakan di repo `barumun-pdo`) |
| Mockup | `DOCS/design/mockup/index.html` |
| Panduan pengembangan (prompt agen) | `DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md` |

Aturan keselarasan (NFR-09, K-40): mockup acuan utama — setiap perubahan perilaku dimulai dari `DOCS/issues/`/backlog →
revisi **mockup → PRD & SRS menyesuaikan** → kode oleh Claude Code. Sesi perencanaan (arsitek) tidak mengubah kode aplikasi.

## Menjalankan Fase 0

1. Hidupkan [PostgreSQL, Redis, dan MinIO](infra/docker/README.md) dengan Docker Compose.
2. Ikuti petunjuk [API](apps/api/README.md), [web](apps/web/README.md), dan [MCP](apps/mcp/README.md).
3. Buka `http://127.0.0.1:5173`. Pemilih peran hanya pratinjau; login PDO belum tersedia.
