# Isu PDO — kontrak `list_units/list_estates/list_subcategories` belum ada di produksi (X-03)

**Untuk** : Tim `barumun-pdo` & `mcp-pdo` · cc Arsitek PT Halotec · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-05
**Acuan** : SRS Penyempurnaan PDO v1.0 **PDO-MCP-01..03**, PDO-ROL-02 · SRS Tool MCP PDO v1.0 ·
SRS RKAP v1.0 MCP-01..03, SRS-20/21 · K-20
**Status** : Terbuka — menunggu rilis `barumun-pdo` dan `mcp-pdo`
**Memblokir** : **Ya** — hampir seluruh layar RKAP di produksi kosong atau galat

## Kondisi sekarang

Server `mcp-pdo` berjalan di produksi dan dapat dijangkau RKAP (`http://mcp-pdo:8080/mcp`,
`initialize` dan `tools/list` berhasil, 26 tool terdaftar). Yang belum cocok adalah **kontraknya**:

| Tool | Jawaban server produksi | Yang diminta kontrak | Akibat di RKAP |
| :--- | :--- | :--- | :--- |
| `list_units` | daftar `{id, code, name, kode, nama}` — **tanpa `is_active`** | tiap unit wajib punya `is_active` (boolean) | `ERR-MCP-02` "Jawaban MCP tidak sesuai skema" |
| `list_estates` | `isError`: `GET /integration/estates gagal: The route api/v1/integration/estates could not be found.` | amplop `{kebun: [...]}`, tiap kebun berisi `units` | `ERR-MCP-01` "MCP sumber tidak tersedia" |
| `list_subcategories` | `isError`: `GET /integration/subcategories gagal: The route api/v1/integration/subcategories could not be found.` | amplop `{subkategori: [...]}` dengan `category` dan `item_count` | `ERR-MCP-01` |

Akar masalahnya ada di **aplikasi PDO**, bukan di server MCP: endpoint REST
`/api/v1/integration/estates` dan `/api/v1/integration/subcategories` belum ada, dan
`/integration/units` belum mengirim `is_active`. Catatan sejalan ada di
`guides/Memo_Claude_Code_Setup_CICD_MCP_2026-12-03.md`: PR #1 `mcp-pdo` masih terbuka,
menunggu perbaikan `is_active`.

## Dampak

RKAP produksi (`https://rkap.barumun-plantation.com`) sudah terpasang penuh dan sehat, tetapi
`rkap:sinkron-referensi` (JOB-02) gagal sehingga cache unit, kebun, dan sub-kategori kosong.
Tanpa daftar unit, layar Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Serapan vs PDO, dan
seluruh Data Dasar tidak punya pijakan. Ini **bukan** soal data mockup yang tidak di-seed:
sesuai K-20 RKAP memang tidak menyalin tabel aplikasi lain, dan seluruh master unit/kebun/
sub-kategori harus datang lewat MCP.

## Usulan

1. Rilis endpoint integrasi PDO: `/api/v1/integration/estates` dan
   `/api/v1/integration/subcategories`, serta tambahkan `is_active` pada `/integration/units`,
   sesuai PDO-MCP-01..03.
2. Merge dan deploy PR #1 `mcp-pdo`.
3. Setelah rilis, jalankan uji kontrak SRS-50 dan `php artisan rkap:sinkron-referensi` di RKAP
   produksi; verifikasi `mcp_call_log` berstatus `ok` untuk ketiga tool.

## Catatan konfigurasi RKAP (sudah dikerjakan, tidak perlu tindakan PDO)

`MCP_PDO_URL`/`MCP_PANEN_URL`/`MCP_PMO_URL` dan tokennya sudah diisi di `.env` server RKAP, dan
kontainer API disambungkan ke jaringan Docker tiap server MCP lewat `JARINGAN_TAMBAHAN`
(`infra/deploy/README.md`). Sebelumnya ketiganya kosong, sehingga setiap panggilan gagal sebagai
"MCP sumber tidak tersedia" sejak 3 Desember 2026.

## Keputusan

<diisi arsitek/pemilik produk>
