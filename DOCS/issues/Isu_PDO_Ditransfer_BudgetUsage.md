# Isu PDO — field `ditransfer` pada `budget_usage` belum tersedia (X-01)

**Untuk** : Tim `barumun-pdo` & `mcp-pdo` · cc Arsitek PT Halotec · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-05
**Acuan** : PRD v1.0 FR-PDO-02, FR-LAP-02 · SRS RKAP v1.0 SRS-31, API-61, MCP-04 ·
SRS Penyempurnaan PDO v1.0 PDO-API-04/05 · SRS Tool MCP PDO v1.0 **PDO-MCP-03** · Mockup `#/serapan`
**Status** : Terbuka — menunggu rilis aplikasi PDO dan server `mcp-pdo`
**Memblokir** : Tidak — S1-13 selesai dan toleran; kolom tampil `—` sampai field tersedia

## Kondisi sekarang

Tool `barumun-pdo.budget_usage` yang berjalan hari ini mengembalikan baris dengan field
`diajukan`, `final`, dan `realisasi`. Field **`ditransfer`** (PDO-MCP-03, revisi dokumen
2026-12-04) belum ada di respons.

Sisi RKAP sudah siap: `App\Integrasi\ValidasiRealisasi::pdo` menerima `ditransfer` sebagai
**field opsional** — bila tidak ada atau `null`, nilainya diteruskan sebagai `null`; bila ada,
wajib bilangan bulat dan **tidak boleh melebihi `final`** (jika melebihi → `ERR-MCP-02`).
`API-61` mengirim `ditransfer` per bulan dan total beserta `belum_ditransfer`, dan layar
*Serapan vs PDO* menulis `—` dengan catatan sumber selama field belum tersedia.

## Yang diharapkan dokumen

SRS Tool MCP PDO **PDO-MCP-03**:

> `ditransfer` = total `transfer_summary` (bagian sudah ditransfer) PDO final pada unit & bulan
> yang sama, dan ≤ `final`.

SRS RKAP **SRS-31**: angka ditransfer adalah transfer HO ke kebun berstatus *committed* untuk PDO
tersebut, dikelompokkan pada **bulan periode PDO** (PDO ditutup tiap akhir bulan; dana ditransfer
pada bulan PDO-nya); selisih terhadap pengajuan final = *belum ditransfer*.

## Usulan

1. Tambahkan `ditransfer` pada `GET /integration/budget-usage` (PDO-API-04/05) dan teruskan di
   tool `budget_usage` server `mcp-pdo`.
2. Pastikan `ditransfer ≤ final` pada setiap baris, dan pengelompokan memakai **bulan periode PDO**,
   bukan tanggal transfer — agar cocok dengan kolom bulan di laporan Serapan.
3. Setelah rilis, jalankan uji kontrak staging (SRS-50) dan konfirmasi ke tim RKAP agar catatan
   "sumber PDO belum mengirim angka ini" pada layar dapat dihapus di handover berikutnya.

## Keputusan

<diisi arsitek/pemilik produk>
