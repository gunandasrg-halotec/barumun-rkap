# Frontend RKAP

React 19, Vite, TypeScript, Tailwind (SRS-01). Layout mengikuti mockup (SRS-04, NFR-08/09).
Fase 2: areal, harga, kegiatan/bahan/satuan/norma, dan kalender/asumsi.
Pilihan tahun mengikuti tahun demo yang disiapkan API (2026 dan 2027).
Layar anggaran belum diaktifkan; kode PRD menandai acuan layar.

Dari `apps/web`, gunakan Node.js 22.13+ dan jalankan API di `127.0.0.1:8000`:

```sh
npm ci
npm run dev
npm run lint
npm test
npm run build
```

Vite meneruskan `/api` ke API lokal. Untuk produksi, arahkan `/api` lewat reverse proxy
pada origin web yang sama. Token hanya di memori; muat ulang halaman meminta login kembali.
Untuk akun pengembangan, lihat petunjuk mode fake di `apps/api/README.md`.

Acuan tampilan: `DOCS/design/mockup/index.html`. Pemetaan API: Lampiran A SRS RKAP.
