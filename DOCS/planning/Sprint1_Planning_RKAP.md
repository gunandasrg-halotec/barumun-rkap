# Sprint 1 Planning — Penyempurnaan RKAP

| | |
| :--- | :--- |
| **Sprint** | 1 — Penyempurnaan RKAP |
| **Periode** | Senin 7 Desember – Jumat 18 Desember 2026 (10 hari kerja) |
| **Backlog** | `planning/Sprint1_Backlog_RKAP.md` (14 story, 63 poin + 2 dependensi eksternal) |
| **Pelaksana** | Claude Code di repo `barumun-rkap` |
| **Penyetuju hasil** | Pemilik produk (review mockup ↔ aplikasi) · Arsitek PT Halotec (review PR) |

## 1. Sasaran sprint

> Aplikasi RKAP menyajikan anggaran dalam **struktur pos OPEX/CAPEX** di halaman **Anggaran Tahunan** (dengan rincian
> per item biaya, ekspor per lembar, dan **mode presentasi**), navigasi baru **Overview / Penyusunan** dengan
> sidebar yang dapat disembunyikan, **gaya tabel seragam**, dan **Serapan vs PDO** yang menampilkan angka
> *Ditransfer* — semuanya sesuai PRD/SRS/mockup per 4 Desember 2026, test hijau, siap diuji di staging.

Sasaran tercapai bila S1-01 s.d. S1-13 *Selesai* (DoD §6). S1-14 boleh bergeser ke sprint berikutnya.

## 2. Bacaan wajib sebelum mulai

1. `AGENTS.md`, `DOCS/CLAUDE.md`, `DOCS/README.md`, `DOCS/CURRENT.md` (Riwayat 2026-12-04 = cakupan sprint).
2. `DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md` §2 (aturan wajib), §6 (Definition of Done), §7.
3. PRD pasal yang dirujuk backlog; SRS RKAP SRS-04, SRS-09/09a, SRS-30/31/33/37, CALC-04/10, API-61/65/70/71,
   ENT-35, MCP-04/08/13; SRS Tool MCP PDO PDO-MCP-03.
4. Mockup `DOCS/design/mockup/index.html` — buka di peramban; layar `#/anggaran`, `#/bulanan`, `#/serapan`,
   `#/rkap`, `#/unit`, sidebar & tombol ☰. Kode JS mockup (fungsi `V.anggaran`, `agItems`, `presOn/presOff`,
   `stripeTables`, `setSide`) adalah **acuan perilaku**, bukan kode untuk disalin mentah.
5. `DOCS/handover/Handover_RKAP_Penyelarasan_2026-12-03.md` — kondisi kode terakhir & cara menjalankan test.

## 3. Urutan kerja dan increment

Kerjakan berurutan; satu **increment = satu branch = satu PR** ke `main`. Jangan mulai increment berikutnya sebelum
test increment sebelumnya hijau.

| Hari | Increment / branch | Story | Hasil yang dapat diperiksa |
| :---: | :--- | :--- | :--- |
| 1–2 | `sprint1/i1-pos-anggaran` | S1-01, S1-02 | Migrasi + seeder pos, API-71, CALC-04/10 dengan uji angka mockup |
| 3 | `sprint1/i2-pos-baru-opex-capex` | S1-03, S1-04 | Unit Ternak, pos baru FR-RKP-15, dasbor/Draft RKAP/arus kas OPEX-CAPEX |
| 4–5 | `sprint1/i3-anggaran-tahunan` | S1-05, S1-06, S1-07 | API-70 + layar `#/anggaran` (rincian per item) + ekspor Excel |
| 6 | `sprint1/i4-navigasi-tabel` | S1-10, S1-11, S1-12 | Menu Overview/Penyusunan, sidebar ☰, gaya tabel seragam di semua layar |
| 7 | `sprint1/i5-presentasi` | S1-08, S1-09 | Komponen layar penuh bersama; presentasi Anggaran per pos & Ringkasan per bulan |
| 8 | `sprint1/i6-serapan-ditransfer` | S1-13 | `ditransfer` di fixture, MCP-04, API-61, layar & kartu Serapan |
| 9 | `sprint1/i7-kpi-sortasi` | S1-14 | KPI potongan sortasi & harga bersih (realisasi `null` sampai X-02) |
| 10 | — | Pengerasan | Uji regresi penuh, lint, build, handover sprint, review dengan pemilik produk |

Catatan urutan: S1-12 (gaya tabel) tidak bergantung apa pun dan boleh ditarik lebih awal bila increment lain
tertahan. Increment 4 dikerjakan setelah increment 3 agar menu *Anggaran Tahunan* menunjuk layar yang sudah ada.

## 4. Kapasitas & poin

| Increment | Poin |
| :--- | :---: |
| i1 | 16 |
| i2 | 10 |
| i3 | 16 |
| i4 | 7 |
| i5 | 8 |
| i6 | 3 |
| i7 | 3 |
| **Total** | **63** |

Komitmen: 60 poin (S1-01 … S1-13). Cadangan: S1-14 (3 poin).

## 5. Aturan kerja selama sprint

- **Commit** diawali kode yang diimplementasikan, mis. `ENT-35 SRS-09a: master pos anggaran`,
  `API-70 SRS-37: rinci per item biaya`, `NFR-11: menu Overview/Penyusunan`, `SRS-31 MCP-04: angka ditransfer`.
- Komentar kode & nama test merujuk kode PRD/SRS (`// FR-LAP-08, SRS-37`, `test_srs37_rinci_per_item`).
- **Jangan menyunting** PRD/SRS/mockup/`data/`. Temuan ketidakselarasan → `DOCS/issues/Isu_Arsitek_<Topik>.md`
  (templat `DOCS/templates/ISSUE.md`), lanjutkan bagian lain, sebutkan di handover.
- Data lintas aplikasi **hanya lewat MCP** tool bernama (K-01, K-20); lokal/CI `MCP_FAKE=true` dengan fixture di
  `apps/api/tests/Fixtures/mcp/`. Perubahan skema fixture mengikuti SRS Tool MCP.
- Angka anggaran dihitung di `App\Domain\Hitung` (NFR-05); web hanya menampilkan. Rp/ha, Rp/kg, % pendapatan
  dikirim API (CALC-10).
- Mode presentasi & sidebar: murni klien (SRS-04) — tidak ada endpoint baru; preferensi sidebar di `localStorage`.

## 6. Definition of Done (per story)

1. Kriteria penerimaan story terpenuhi dan cocok dengan layar mockup (urutan kolom, label, perilaku).
2. Test: PHPUnit untuk setiap `CALC-`/aturan/endpoint baru (status, peran, cakupan unit); Vitest untuk komponen web
   baru; uji kontrak fixture MCP bila skema berubah.
3. Semua perintah verifikasi hijau:
   - `apps/api`: `composer install`, `vendor/bin/pint --test`, `vendor/bin/phpunit` (DB `rkap_test`)
   - `apps/web`: `npm ci`, `npm run lint`, `npm test`, `npm run build`
   - `apps/mcp`: `npm ci`, `npm run lint`, `npm test`
4. Migrasi berurutan dan dapat di-rollback; tidak ada rahasia di repo.
5. PR berisi: story & kode SRS yang tercakup, tangkapan layar layar yang berubah, catatan isu yang dibuka.
6. Tidak ada TODO diam-diam — keterbatasan (mis. `ditransfer` `null` sebelum X-01) tertulis di handover.

## 7. Risiko & mitigasi

| Risiko | Dampak | Mitigasi |
| :--- | :--- | :--- |
| K-35 menyentuh skema & mesin hitung inti | Regresi angka dasbor/arus kas | Kerjakan i1 lebih dulu dengan uji angka mockup; jalankan seluruh test lama tiap increment |
| X-01 (PDO `ditransfer`) belum rilis | Kolom Ditransfer kosong di staging | S1-13 toleran field hilang (`null` → `—`); catat di handover; teruskan SRS PDO ke tim `barumun-pdo` |
| X-02 (Panen PNN-T-04) belum rilis | KPI realisasi sortasi kosong | Realisasi `null`; S1-14 boleh bergeser |
| Tabel lebar (7 unit × 3 kolom) di mode presentasi | Sulit dibaca di layar kecil | Kolom pos & header menempel; gulir horizontal; uji di 1366 px dan 1920 px |
| Gaya tabel global mengubah semua layar | Tampilan tabel khusus (input sel, kolom menempel) rusak | Terapkan lewat satu utilitas; tangkapan layar semua layar sebelum/sesudah di PR i4 |
| Ketidakselarasan dokumen ditemukan saat kerja | Story tertahan | Buka isu, kerjakan story lain, eskalasi ke arsitek di review harian |

## 8. Ritme & pelaporan

- **Awal tiap increment:** baca ulang story + pasal yang dirujuk; rencana singkat di deskripsi PR.
- **Akhir tiap increment:** PR + ringkasan (story selesai, test, isu). Pemilik produk me-review terhadap mockup.
- **Akhir sprint (hari 10):** `DOCS/handover/Handover_RKAP_Sprint1_<YYYY-MM-DD>.md` — story selesai/bergeser, kode
  SRS tercakup, hasil test (jumlah tes), isu dibuka, status X-01/X-02, langkah uji staging.
- **Review sprint:** demo layar Anggaran Tahunan (normal & presentasi), Ringkasan per bulan (presentasi), navigasi
  baru & sidebar, gaya tabel, Serapan dengan Ditransfer — dibandingkan langsung dengan mockup.

## 9. Prompt untuk Claude Code

Tempel di sesi Claude Code (root repo `barumun-rkap`), lalu ganti `<n>` per increment:

```
Baca AGENTS.md, DOCS/CLAUDE.md, DOCS/CURRENT.md, DOCS/planning/Sprint1_Planning_RKAP.md dan
DOCS/planning/Sprint1_Backlog_RKAP.md. Kerjakan increment i<n> sesuai tabel §3 Sprint1_Planning_RKAP.md:
buat branch-nya dari main, implementasikan story yang tercantum sampai memenuhi kriteria penerimaan di backlog dan
Definition of Done §6, jalankan semua perintah verifikasi, commit dengan awalan kode PRD/SRS, push, dan buka PR.
Jangan menyunting PRD/SRS/mockup; temuan ketidakselarasan tulis sebagai isu di DOCS/issues/. Akhiri dengan ringkasan
story selesai, hasil test, dan isu yang dibuka.
```
