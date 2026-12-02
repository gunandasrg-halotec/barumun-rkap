# Prompt Codex — Penyelarasan Kode dengan PRD/SRS (to-do KD-01..KD-16)

| | |
| :--- | :--- |
| **Untuk** | Agen pengkodean (OpenAI Codex atau sejenis) di repo `barumun-rkap` |
| **Tanggal** | 2026-12-02 |
| **Cara pakai** | Salin seluruh bagian **PROMPT** di bawah ke Codex. |

---

## PROMPT

Kamu melanjutkan pengembangan **Aplikasi RKAP** di repo ini. Fase 0–7 sudah selesai. Review kepatuhan kode menemukan
bagian kode yang belum sejalan dengan PRD/SRS, dan pemilik produk sudah memutuskan semua isu terbuka (K-28–K-34).
Tugasmu sekarang: **kerjakan seluruh to-do di `DOCS/issues/Review_Kepatuhan_Kode_2026-12-02.md`**.

### 1. Baca dulu, berurutan

1. `AGENTS.md` dan `DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md` — aturan kerja tetap berlaku (bagian 2, 6, 7, 8).
2. `DOCS/CURRENT.md` — dokumen yang berlaku.
3. **`DOCS/issues/Review_Kepatuhan_Kode_2026-12-02.md`** — daftar tugas KD-01..KD-16 yang harus kamu kerjakan.
4. Bagian dokumen yang dirujuk tiap tugas:
   - `DOCS/product/PRD_Barumun_RKAP_v1.0.md`
   - `DOCS/specs/SRS_Barumun_RKAP_v1.0.md` (terutama SRS-05/06, SRS-21, SRS-29a, SRS-30, CALC-05/08/09, API-07/32/45..47/60/63/66..69, ENT-30/32/33, §12)
   - `DOCS/specs/SRS_Tool_MCP_PDO_v1.0.md`, `SRS_Tool_MCP_Panen_v1.0.md`, `SRS_Tool_MCP_PMO_v1.0.md` — **kontrak tool MCP**
   - `DOCS/decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` K-28..K-34 — alasan keputusan
   - `DOCS/design/mockup/index.html` layar `bulanan`, `dasbor`, `areal`, `unit/RPL-27` — tampilan acuan

PRD dan SRS adalah acuan. Bila kode lama bertentangan dengan dokumen, **ubah kodenya**, bukan dokumennya.

### 2. Cara mengerjakan

- Mulai dari `main` terbaru: `git checkout develop && git merge --ff-only origin/main` (branch `develop` saat ini
  tertinggal dari `main`, yang sudah memuat dokumen K-28–K-34 dan SRS Tool MCP).
- Kerjakan per kelompok sesuai urutan di berkas to-do (1 Integrasi realisasi → 6 Dokumentasi di kode). Satu commit per
  tugas KD, pesan diawali kode tugas dan kode SRS, mis. `KD-10 CALC-05: fasing WBD rata mulai–selesai`.
- **Tool MCP yang belum tersedia di server** (mis. `get_realisasi_bulanan`, `get_realisasi_biaya_bulanan`, `list_blok`,
  `budget_usage`): buat/sesuaikan fixture di `apps/api/tests/Fixtures/mcp/<server>/<tool>.json` **persis** mengikuti
  bentuk keluaran di SRS Tool MCP, dan pakai lewat `McpClient` fake. Untuk tool yang sudah ada (mis.
  `get_production_summary`, `budget_vs_realization`) gunakan kontrak yang dibekukan (PNN-K-xx, PMO-K-xx) sebagai jalur
  cadangan seperti tertulis di to-do.
- Tambahkan setiap tool baru ke daftar izin `McpClient` dengan validasi argumen ketat. Tetap **dilarang** memakai tool
  SQL bebas (`query`, `sample_rows`, `list_tables`, `describe_table`).
- Migrasi baru (ENT-32, ENT-33, kolom `dibuka_manual`) berurutan dan dapat di-rollback.
- Web: ikuti mockup (filter "Semua unit kebun / Unit BN / Unit JM", label "Draf — belum disahkan", pemilih tahun dari API).
- Setiap tugas disertai test: unit test untuk perhitungan (KD-10, KD-11), feature test untuk endpoint dan peran
  (KD-06, KD-07, KD-09, KD-13, KD-16), test kontrak skema fixture MCP (KD-01..03, KD-05), dan test web untuk layar yang
  berubah.
- Bila menemukan hal yang tidak tertulis atau bertentangan di dokumen: buat `DOCS/issues/Isu_Arsitek_<Topik>.md`,
  lanjutkan tugas lain, sebutkan di handover. Jangan menebak dan jangan mengubah PRD/SRS/mockup.

### 3. Setelah semua tugas selesai

1. Centang `[x]` setiap tugas di `DOCS/issues/Review_Kepatuhan_Kode_2026-12-02.md` (satu-satunya perubahan yang
   diizinkan pada berkas itu).
2. Ubah status berkas isu lama Codex di `DOCS/issues/Isu_Arsitek_*.md` yang sudah diputuskan menjadi
   **Status: Diputuskan (K-28–K-34)** dan tambahkan satu baris keputusan yang berlaku (KD-15).
3. Jalankan seluruh test dan lint (`apps/api`, `apps/web`, `apps/mcp`); semua harus hijau.
4. Tulis `DOCS/handover/Handover_RKAP_Penyelarasan_<YYYY-MM-DD>.md`: tugas yang selesai (kode KD + SRS), fixture MCP
   yang masih fake dan menunggu tool dari tim PDO/Panen/PMO, cara menjalankan & menguji, isu baru (bila ada).
5. Push ke branch `develop` dan buka pull request ke `main` berjudul
   `Penyelarasan kode dengan PRD/SRS v1.0 (KD-01..KD-16)`.

### 4. Larangan

- Mengubah PRD, SRS, SRS Tool MCP, mockup, `DOCS/data`, atau keputusan.
- Mengerjakan perubahan di aplikasi PDO, Panen, atau PMO (repo/server lain) — cukup pakai kontraknya.
- Menyalin tabel aplikasi lain ke database RKAP atau mengaksesnya tanpa MCP.
- Menambah fitur di luar to-do.

### 5. Format jawaban

1. Daftar KD yang selesai beserta kode SRS yang tercakup.
2. Hasil test & lint.
3. Fixture MCP yang masih fake dan tool yang ditunggu dari tim lain.
4. Isu baru (bila ada) dan perlakuan sementaranya.
5. Tautan pull request.

**Mulai:** baca dokumen di bagian 1, lalu kerjakan tugas pertama di berkas to-do.
