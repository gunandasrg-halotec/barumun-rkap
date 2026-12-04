# Isu Aplikasi Panen — field berat kirim & potongan sortasi belum tersedia (X-02)

**Untuk** : Tim Aplikasi Panen & `mcp-panen` · cc Arsitek PT Halotec · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-05
**Acuan** : PRD v1.0 BR-STR-02, FR-DAT-09 · SRS RKAP v1.0 ENT-14, MCP-08, SRS-37 ·
SRS Tool MCP Panen v1.0 **PNN-T-04** (field tambahan, K-37) · Mockup `#/anggaran` kartu *KPI kebun penjual TBS*
**Status** : Terbuka — menunggu rilis Aplikasi Panen dan server `mcp-panen`
**Memblokir** : Tidak — S1-14 selesai untuk sisi anggaran; realisasi `null` sampai field tersedia

## Kondisi sekarang

Tool `barumun-panen.get_realisasi_bulanan` mengembalikan `kg_netto`, `janjang`, `hari_panen`,
`bjr`, `pendapatan_sp`, `harga_rata_kg`, dan `trip_pks`. Field tambahan K-37 — **`kg_kirim`**,
**`potongan_kg`**, dan **`potongan_persen`** — belum ada di respons.

Sisi RKAP sudah siap: `App\Integrasi\KontrakPanen` menerima ketiga field sebagai **opsional**;
bila ada, `potongan_kg ≤ kg_kirim` dan `kg_netto = kg_kirim − potongan_kg` diverifikasi
(pelanggaran → `ERR-MCP-02`). `API-70` mengirim blok `kpi.potongan_sortasi_persen` dan
`kpi.harga_bersih` dengan nilai **anggaran** dihitung dari target per kebun (ENT-14
`target_potongan_sortasi`) dan **realisasi `null`** selama field belum tersedia; layar menulis
"belum ditetapkan" / "—".

## Yang diharapkan dokumen

SRS Tool MCP Panen **PNN-T-04** (field tambahan, K-37):

> Per bulan ditambahkan, dari baris SP yang sama dengan `kg_netto`: `kg_kirim` = Σ (bruto − tara),
> `potongan_kg` = Σ potongan sortasi, `potongan_persen` = potongan_kg ÷ kg_kirim × 100
> (2 desimal; `null` bila kg_kirim = 0). Berlaku `kg_netto = kg_kirim − potongan_kg`.

SRS RKAP **SRS-37** (blok `kpi`): `potongan_sortasi_persen` realisasi s.d. bulan =
Σ `potongan_kg` ÷ Σ `kg_kirim`; `harga_bersih` realisasi = (Σ `pendapatan_sp` − realisasi A2) ÷
Σ `kg_kirim`. Nilai gabungan ditimbang dengan kg.

## Usulan

1. Tambahkan `kg_kirim`, `potongan_kg`, dan `potongan_persen` pada `get_realisasi_bulanan`,
   diambil dari baris surat pengantar (SP) PKS yang sama dengan `kg_netto` — per unit
   (BN dan JM tidak digabung, PNN-U-02).
2. Pastikan `kg_netto = kg_kirim − potongan_kg` pada setiap bulan agar lolos uji kontrak RKAP.
3. Setelah rilis, jalankan uji kontrak staging (SRS-50); tim RKAP melengkapi perhitungan
   **realisasi** `harga_bersih` (memerlukan realisasi pos A2 per unit) pada iterasi berikutnya.

## Keputusan

<diisi arsitek/pemilik produk>
