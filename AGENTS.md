# AGENTS.md — Aturan untuk agen pengkodean (Codex, Claude, dll.)

1. Instruksi pengembangan lengkap: **`DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md`** — baca dan ikuti.
2. Aturan dokumen: `DOCS/CLAUDE.md` dan `DOCS/README.md`. Dokumen yang berlaku: `DOCS/CURRENT.md`.
3. Jangan menyunting `DOCS/` selain menambah berkas di `DOCS/issues/` dan `DOCS/handover/`.
4. Kode merujuk kode PRD/SRS yang diimplementasikan (`FR-`, `BR-`, `SRS-`, `ENT-`, `CALC-`, `API-`, `RKT-`);
   commit diawali kode tersebut.
5. Data lintas aplikasi (PDO, Panen, PMO, Mekari) hanya lewat MCP tool domain bernama — tanpa akses database
   langsung, tanpa tool SQL bebas, tanpa menyalin tabel (K-01, K-20).
6. Bahasa antarmuka dan dokumen: Indonesia.
