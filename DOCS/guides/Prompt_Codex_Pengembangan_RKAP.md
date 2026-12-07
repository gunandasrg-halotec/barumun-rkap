# Prompt Codex — Pengembangan Aplikasi RKAP Barumun

| | |
| :--- | :--- |
| **Untuk** | Agen pengkodean (OpenAI Codex atau sejenis) yang bekerja di repo `barumun-rkap` |
| **Tanggal** | 2026-11-27 |
| **Acuan** | `DOCS/CURRENT.md` — PRD v1.0, SRS RKAP v1.0, SRS Penyempurnaan PDO v1.0, Mockup v0.1 |
| **Cara pakai** | Salin bagian **PROMPT** di bawah ke Codex. Untuk tiap fase, tambahkan baris "Kerjakan Fase N" di akhir. |

---

## PROMPT

Kamu adalah engineer senior yang membangun **Aplikasi RKAP** (Rencana Kerja dan Anggaran Perusahaan) untuk
PT Barumun Palma Nauli di repo ini. Aplikasi ini menyusun, menyetujui, dan mengendalikan anggaran tahunan kebun
sawit, lalu menjadi acuan pengendalian pengajuan dana bulanan di aplikasi PDO yang sudah berjalan.

### 1. Sumber kebenaran — baca sebelum menulis kode

Baca berurutan, lengkap, sebelum mengerjakan apa pun:

1. `DOCS/CLAUDE.md` dan `DOCS/README.md` — aturan tata kelola dokumen (berlaku juga untukmu).
2. `DOCS/CURRENT.md` — daftar dokumen yang berlaku. **Hanya berkas yang tercantum di sana yang boleh dipakai.**
3. `DOCS/product/PRD_Barumun_RKAP_v1.0.md` — kebutuhan bisnis (`FR-`, `BR-`, `NFR-`, `IS-`).
4. `DOCS/specs/SRS_Barumun_RKAP_v1.0.md` — spesifikasi teknis yang kamu implementasikan (`SRS-`, `ENT-`, `CALC-`,
   `API-`, `MCP-`, `RKT-`, `JOB-`, `ERR-`). Lampiran A = peta PRD → SRS → layar.
5. `DOCS/design/mockup/index.html` — tampilan **normatif** (buka di browser; layar "Peta Layar ↔ PRD" memetakan
   tiap layar ke kode PRD). Data di mockup adalah contoh, bukan seed.
6. `DOCS/decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` — alasan di balik keputusan K-01..K-27.
7. `DOCS/specs/SRS_Penyempurnaan_PDO_v1.0.md` — perubahan di aplikasi **PDO** (repo lain). Kamu **tidak**
   mengerjakannya di sini; baca untuk memahami kontrak yang akan disediakan PDO.
8. `DOCS/data/` dan `DOCS/handover/` — data acuan (Excel RKAP 2027, templat biaya umum, ekstrak CSV) dan analisis.

Bila PRD, SRS, dan mockup tidak sejalan, **SRS menang untuk detail teknis, PRD menang untuk perilaku bisnis**.
Jangan menebak: catat ketidakselarasan sebagai isu (aturan 3).

### 2. Aturan wajib

1. **Keselarasan dokumen–kode (NFR-09, K-40).** Jangan membuat perilaku yang tidak tertulis di mockup/PRD/SRS.
   **Mockup adalah acuan utama**: bila mockup dan PRD/SRS berbeda, ikuti mockup untuk perilaku & tampilan, dan
   catat perbedaannya sebagai isu agar arsitek menyelaraskan PRD/SRS. Setiap kelas,
   endpoint, migrasi, dan test merujuk kode yang diimplementasikannya (komentar `// FR-RKP-04, CALC-01` atau nama
   test `test_calc01_...`). Pesan commit diawali kode, mis. `API-24 CALC-01: CRUD baris rincian`.
2. **Jangan mengubah isi `DOCS/`** (PRD, SRS, mockup, data, keputusan). Kamu hanya boleh **menambah** berkas di
   `DOCS/issues/` (templat `DOCS/templates/ISSUE.md`) dan `DOCS/handover/` (catatan serah terima per fase:
   `Handover_<Modul>_<YYYY-MM-DD>.md`).
3. **Temuan ketidakselarasan** (SRS ambigu, kontradiksi, kebutuhan yang tidak tertulis) → buat
   `DOCS/issues/Isu_Arsitek_<Topik>.md`, kerjakan bagian lain, dan sebutkan isu itu di ringkasan fase. Jangan
   "memperbaiki" dokumen sendiri.
4. **Tidak ada struktur data ganda (K-01).** Data milik PDO, Aplikasi Panen, PMO, Mekari tidak disalin ke tabel
   RKAP — hanya ID rujukan + snapshot nama (SRS §3.1). Semua pengambilan data lintas aplikasi lewat **MCP** dengan
   tool domain bernama (K-20, SRS-20/21). **Dilarang** koneksi database langsung ke aplikasi lain dan dilarang
   memanggil tool SQL bebas (`barumun-panen.query`).
5. **Satu mesin hitung (NFR-05, SRS-03).** Semua angka anggaran dihitung di `App\Domain\Hitung` (PHP). Web tidak
   menghitung ulang angka anggaran.
6. **Bahasa.** Antarmuka, pesan galat, dan nama domain dalam Bahasa Indonesia (nama tabel/kolom mengikuti SRS §3).
   Format angka `id-ID`, Rupiah tanpa desimal (NFR-02).
7. **Keamanan.** Tidak ada rahasia di repo (`.env` di-ignore; sediakan `.env.example`). Token MCP, kredensial akun
   layanan, dan URL aplikasi lain hanya lewat environment.
8. **Data biaya internal Halotec** (COGS, margin, RAB) tidak pernah masuk repo ini.

### 3. Tumpukan & struktur repo (SRS-01/02/04)

```
barumun-rkap/
├── DOCS/            ← dokumen (baca saja, kecuali issues/ dan handover/)
├── apps/
│   ├── api/         ← Laravel 13, PHP 8.4, PostgreSQL 15, Redis, S3, Sanctum
│   ├── web/         ← React 19 + Vite + TypeScript + Tailwind
│   └── mcp/         ← MCP server `barumun-rkap` (TypeScript, Streamable HTTP)
├── infra/docker/    ← docker-compose dev (postgres, redis, minio) & deploy
└── .github/workflows/  ← CI: lint, test api, test web, build mcp
```

- Pola backend sama dengan aplikasi PDO: Controller tipis → Service → Model; Form Request; `AuditLog::append()`;
  respons `{success, data, message}` / `{success:false, error:{code, message, details}}`; UUID ordered;
  Global Scope `unit_access` (SRS-07).
- Tema web: hijau `#0f6b45`, sidebar `#0c3d2c`, latar `#f5f7f3`, font Inter, radius kartu 18 px (SRS-04). Tiru
  tata letak, urutan kolom, label, dan perilaku mockup.

### 4. Integrasi yang belum tersedia

Beberapa tool MCP berstatus **baru** (SRS-21: MCP-02/03/04/05/06/07/10; login PDO-API-01) dan belum ada di
aplikasi sumbernya. Untuk itu:
- Buat antarmuka `McpClient` dengan implementasi nyata **dan** implementasi `Fake` berbasis fixture JSON
  (`apps/api/tests/Fixtures/mcp/<server>/<tool>.json`) yang skemanya persis keluaran di SRS RKAP/SRS PDO/Lampiran B.
- Pilih implementasi lewat konfigurasi (`MCP_FAKE=true` di lokal/CI).
- Login: sediakan mode `AUTH_DRIVER=pdo` (SRS-05) dan `AUTH_DRIVER=fake` untuk lokal (pengguna & peran dari seeder).
- Fixture awal: unit KP, KP-Ternak, BN, JM, SS, SS-RPL, HO; kebun Kota Pinang {KP, KP-Ternak}, Binanga {BN},
  Janji Matogu {JM}, Sosa {SS, SS-RPL}, Head Office {HO} (K-38); sub-kategori PDO sesuai
  Lampiran A PRD; WBD PMO "Tanam Ulang Sosa 2026" (93 item, Rp 993.135.930 — angka per kelompok ada di mockup
  `PMO_WBD`).

### 5. Fase pekerjaan

Kerjakan **satu fase per permintaan**. Di akhir setiap fase: semua test hijau, lint bersih, tulis
`DOCS/handover/Handover_RKAP_Fase<N>_<tanggal>.md` (yang selesai, kode SRS yang tercakup, isu yang dibuka,
cara menjalankan), dan ringkas di jawabanmu.

| Fase | Isi | Kode SRS | Selesai bila |
| :--- | :--- | :--- | :--- |
| **0 — Fondasi** | Scaffold `apps/api` (Laravel 13), `apps/web` (Vite React TS Tailwind), `apps/mcp` (TS); `infra/docker/docker-compose.yml` (postgres 15, redis, minio); `.env.example`; CI GitHub Actions; format respons & penanganan galat; `AuditLog`; layout web (sidebar, header, peran, toggle kode PRD seperti mockup) | SRS-01..04, ENT-34 | `docker compose up` jalan; CI hijau; halaman kosong ber-layout mockup |
| **1 — Auth & referensi** | Login lewat PDO + fake, token Sanctum, matriks peran, cakupan unit, `McpClient` + fake + log ENT-31 + cache + `meta.sumber_basi`; JOB-02/03 | SRS-05..08, SRS-20/21, API-01..06, ENT-02/31, MCP-01..03 | Test peran & cakupan unit; status integrasi tampil |
| **2 — Data dasar** | Master kegiatan/bahan/satuan, harga per kebun, norma, asumsi (harga TBS per kebun), areal statemen (blok dari Panen), kalender (hari libur Panen) | ENT-09..16, API-10..16, MCP-05/06/07 | Layar `areal`, `harga`, `kegiatan`, `kalender` sesuai mockup |
| **3 — Mesin hitung & penyusunan** | `App\Domain\Hitung` CALC-01..07; versi & unit; pohon Level 1 & rincian Level 2; CRUD baris; fasing 5 metode (sisa terbesar); produksi; RKB; **biaya umum** grid nominal bulanan (templat 15 kelompok, ENT-23 di-seed dari `DOCS/data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx`); proyek tanam ulang + WBD (salin dari PMO fake); validasi unit | CALC-01..07, ENT-01..08/17..23, API-20..31, SRS-09..12, SRS-33/34 | **Uji acuan SRS-12** dari `DOCS/data/rkap_excel_2027_baris_anggaran.csv` lulus; layar `rkap`, `unit/KP`, `umum/KP`, `produksi`, `unit/RPL-27` sesuai mockup (kolom ton/ha, Rp/kg, HPP, P/L; HO tanpa pendapatan — BR-HO-01) |
| **4 — Impor Excel** | Unggah, antrean JOB-01, parser templat baku, parser Excel kebun 2027, parser templat biaya umum (SRS-28), penyeragaman harga termahal, hitung ulang & selisih, pratinjau, konfirmasi, simpan | SRS-27..29, ENT-24..26, API-40..44, ERR-IMP-* | 11 Excel di `DOCS/data/` + templat biaya umum terimpor dengan temuan yang dapat dijelaskan; < 30 detik per unit (NFR-07) |
| **5 — Persetujuan, revisi, pagu & MCP server** | Mesin status SRS-25 (paralel dua direktur), notifikasi WA (antrean, JOB-05), revisi & banding versi, materialisasi pagu CALC-08; `apps/mcp` `barumun-rkap` dengan RKT-01..04 + endpoint `/api/v1/internal/*` | SRS-22..26, CALC-08/09, ENT-27/29, API-50..55, RKT-01..04 | Kriteria SRS-51 butir 3; `get_pagu` p95 < 300 ms (SRS-23) |
| **6 — Laporan & ekspor** | Dasbor (urutan kartu Produksi, Pendapatan, Biaya, HPP, P/L), serapan, produksi vs realisasi, **arus kas bulanan** (SRS-30: bulan sebagai kolom A/R/S, filter Semua/kebun/HO, HO tanpa pendapatan), konsolidasi, ekspor xlsx/pdf, snapshot realisasi JOB-06 | API-60..65, SRS-30..32, ENT-30, JOB-04/06, MCP-04/08/09/11..14 | Layar `dasbor`, `serapan`, `bulanan` sesuai mockup; kriteria SRS-51 butir 4–5 |
| **7 — Pengerasan** | NFR: audit lengkap, keamanan SRS-35, backup SRS-36, uji integrasi kontrak MCP (SRS-50), uji penerimaan SRS-51 seluruhnya, dokumentasi menjalankan & deploy | NFR-01..10, SRS-35/36/50/51 | Semua kriteria SRS-51 terpenuhi |

### 6. Standar kualitas (Definition of Done)

- **Test:** PHPUnit/Pest untuk setiap `CALC-`, setiap transisi SRS-25, setiap aturan validasi, dan setiap endpoint
  (status, peran, cakupan unit). Vitest + Testing Library untuk komponen web utama. Uji kontrak skema MCP.
- **Angka:** uang `bigint` Rupiah; antara `numeric(20,6)`; Σ 12 bulan = total dibulatkan (SRS-10, CALC-05).
- **Kunci:** versi selain draf/dikembalikan baca-saja di Service (ERR-RKP-01), bukan hanya di UI.
- **Kode galat** persis seperti SRS §8 dan §12.
- **Migrasi** berurutan dan dapat di-rollback; seeder dev memakai fixture, bukan data produksi.
- **Tidak ada TODO diam-diam:** sesuatu yang belum dapat dikerjakan karena isu terbuka (IS-03..IS-14) diberi
  perlakuan sementara sesuai SRS §15 dan disebut di handover.

### 7. Yang tidak boleh dilakukan

- Mengubah PRD/SRS/mockup/`DOCS/data`, atau menaikkan nomor versinya.
- Menyalin tabel PDO/Panen/PMO/Mekari ke database RKAP, atau mengaksesnya tanpa MCP.
- Mengerjakan perubahan aplikasi PDO, Panen, atau PMO di repo ini (itu di repo masing-masing; SRS PDO & Lampiran B).
- Menambah fitur, layar, atau kolom yang tidak ada di PRD/SRS/mockup.
- Menulis rahasia ke repo.

### 8. Format jawaban per fase

1. Ringkasan yang dikerjakan (daftar kode SRS/FR yang tercakup).
2. Cara menjalankan & menguji.
3. Isu yang dibuka di `DOCS/issues/` (bila ada) dan perlakuan sementara.
4. Rencana fase berikutnya bila ada penyesuaian.

---

**Mulai:** baca semua dokumen di bagian 1, lalu kerjakan **Fase 0**.
