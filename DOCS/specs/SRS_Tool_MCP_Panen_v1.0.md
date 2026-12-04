# SRS Penambahan Tool MCP — Aplikasi Panen (`barumun-panen`)

| | |
| :--- | :--- |
| **Versi** | 1.0 |
| **Tanggal** | 2026-12-02 |
| **Aplikasi sasaran** | Server MCP `barumun-panen` yang **sudah berjalan** di server AWS yang sama dengan RKAP (K-21). Tidak ada server baru. |
| **Dasar** | PRD RKAP v1.0 §10 · SRS RKAP v1.0 SRS-21 (MCP-05/06/07/08/09/12), RKT-02, Lampiran B (B-1..B-4, B-8) · K-20, K-22, K-32, K-34 |
| **Pemakai** | Aplikasi RKAP (`rkap-api`, McpClient — SRS RKAP SRS-20) |
| **Kondisi awal** | Diperiksa lewat MCP 2026-12-02: database PostgreSQL skema `public`, 37 tabel; tool domain yang ada: `get_production_summary`, `get_production_trend`, `get_production_vs_target`, `get_harga_tbs_trend`, `get_pemeliharaan_vs_rencana`, dll.; tool generik `query`, `list_tables`, `describe_table`, `sample_rows` |

> **Kode**: `PNN-T-xx` tool baru, `PNN-K-xx` kontrak tool yang sudah ada (dibekukan), `PNN-INT-xx` integrasi lain,
> `PNN-ERR-xx` galat. Setiap PR di server MCP Panen mencantumkan kode ini.

## 1. Latar belakang

RKAP dilarang memakai tool SQL bebas (`query`) karena akan bergantung pada struktur tabel Panen (K-20). Data blok, hari
libur, dan tarif pekerjaan saat ini hanya bisa diambil lewat `query`/`sample_rows`, sehingga perlu **tool domain**.
Realisasi bulanan juga belum tersedia dalam satu panggilan per unit per tahun.

## 2. Ketentuan umum

**PNN-U-01 — Bentuk.** Tool ditambahkan ke server `barumun-panen` yang ada, mengikuti pola tool domain yang sudah ada
(nama `snake_case`, deskripsi bahasa Indonesia, argumen tervalidasi, jawaban JSON). **Hanya baca.**

**PNN-U-02 — Identitas unit.** Argumen `unit` menerima `Kebun.id`, `Kebun.kode` (`KP`, `SS`, `BN`, `JM`), atau `Kebun.nama`
— sama dengan argumen `kebun` pada tool yang ada. Di Aplikasi Panen, tabel `Kebun` berisi **unit** (BN dan JM terpisah),
sesuai unit PDO. Keluaran selalu memuat `unit_kode` dan `unit_id`.

**PNN-U-03 — Angka.** Luas `numeric` (ha, 2 desimal), berat dalam **kg** bulat, uang dalam **Rupiah** bulat. Nilai yang
tidak ada → `null`, bukan 0.

**PNN-U-04 — Kinerja.** Jawaban < 2 detik untuk satu unit satu tahun.

**PNN-U-05 — Galat.**

| Kode | Arti |
| :--- | :--- |
| PNN-ERR-01 | Unit tidak dikenal |
| PNN-ERR-02 | Tahun di luar 2020–2100 |
| PNN-ERR-03 | Argumen tidak sah (format) |

## 3. Tool baru

### PNN-T-01 — `list_blok` (RKAP MCP-05, B-1)

**Deskripsi:** Daftar blok tanaman per unit beserta tahun tanam, luas, jumlah pokok, dan status.

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `unit` | string | ✓ | PNN-U-02 |

**Sumber:** `Blok` (id, kebun_id, nama, tahun_tanam, luas_ha, jumlah_pokok, status) join `Kebun`.

**Keluaran:**
```json
{ "unit_id": "KB-3F2209F5", "unit_kode": "KP",
  "blok": [ { "id": "BL-…", "kode_blok": "I A", "tahun_tanam": 1991, "luas_ha": 16.18,
              "jumlah_pokok": 1871, "status": "TM",
              "komposisi_pokok": null } ],
  "total_luas_ha": 0, "total_pokok": 0 }
```
`komposisi_pokok` (produktif, sisipan, jantan, mati) = `null` sampai Panen menyimpan data tersebut (FR-DAT-02). Urutan
berdasarkan `kode_blok`.

### PNN-T-02 — `list_hari_libur` (RKAP MCP-06, B-2)

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `tahun` | integer | ✓ | 2020–2100 |

**Sumber:** `HariLibur` (tanggal, keterangan).

**Keluaran:** `{ "tahun": 2027, "hari_libur": [ { "tanggal": "2027-03-20", "keterangan": "Cuti Bersama" } ] }` — urut tanggal.

### PNN-T-03 — `list_tarif_pekerjaan` (RKAP MCP-07, B-3)

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `unit` | string | ✓ | PNN-U-02 |
| `aktif_saja` | boolean | — | default `true` (pakai `Pekerjaan.is_active`) |

**Sumber:** `TarifPekerjaan` (kebun_id, pekerjaan_id, satuan, harga, volume_default) join `Pekerjaan` (nama, is_active).

**Keluaran:**
```json
{ "unit_kode": "KP",
  "tarif": [ { "pekerjaan_id": "PK-FB8F9900", "nama_pekerjaan": "…", "satuan": "hk",
               "tarif": 65000, "volume_default": 1, "aktif": true } ] }
```
Tarif adalah tarif yang berlaku saat ini (Panen belum menyimpan tanggal berlaku); RKAP menyimpan snapshot saat
penyusunan.

### PNN-T-04 — `get_realisasi_bulanan` (RKAP MCP-08, SRS-30, K-34)

Satu panggilan untuk seluruh realisasi bulanan satu unit satu tahun, agar RKAP tidak memanggil
`get_production_summary` 12 kali.

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `unit` | string | ✓ | PNN-U-02 — **per unit**, BN dan JM tidak digabung |
| `tahun` | integer | ✓ | |

**Definisi** (sama persis dengan `get_production_summary`): `kg_netto` = berat netto PKS (bruto − tara − potongan)
menurut tanggal Traksi; `pendapatan_sp` = `pendapatan_tbs_rp` (berat netto × harga pada surat pengantar).

**Field tambahan (K-37).** Kebun tidak memiliki timbangan; semua berat berasal dari surat pengantar (SP) yang
diterbitkan PKS pembeli. Per bulan ditambahkan, dari baris SP yang sama dengan `kg_netto`:
`kg_kirim` = Σ (bruto − tara), `potongan_kg` = Σ potongan sortasi, `potongan_persen` = potongan_kg ÷ kg_kirim × 100
(2 desimal; `null` bila kg_kirim = 0). Berlaku `kg_netto = kg_kirim − potongan_kg`.

**Keluaran:**
```json
{ "unit_kode": "JM", "tahun": 2026,
  "bulan": [ { "bulan": 1, "kg_netto": 4790, "janjang": 1626, "hari_panen": 5, "bjr": 2.51,
               "pendapatan_sp": 0, "harga_rata_kg": 0, "trip_pks": 0,
               "kg_kirim": 4890, "potongan_kg": 100, "potongan_persen": 2.04 } ],
  "dihitung_pada": "2026-12-02T08:00:00+07:00" }
```
Bulan yang belum berjalan tidak dicantumkan. `harga_rata_kg` = pendapatan_sp ÷ kg_netto (tertimbang).

## 4. Kontrak tool yang sudah ada (dibekukan)

RKAP memakai tool berikut apa adanya. Nama tool, nama argumen, dan nama field keluaran di bawah **tidak boleh diubah**
tanpa pemberitahuan ke tim RKAP; penambahan field boleh.

| Kode | Tool | Argumen | Field yang dipakai RKAP | Dipakai untuk |
| :--- | :--- | :--- | :--- | :--- |
| PNN-K-01 | `get_production_summary` | `start_date`, `end_date`, `kebun?` | `per_kebun[].kebun`, `total_ton`, `total_janjang`, `hari_panen`, `avg_kg_per_tandan`, `pendapatan_tbs_rp` | Cadangan PNN-T-04 |
| PNN-K-02 | `get_production_trend` | `kebun?`, `tahun?` | `tren[].bulan`, `total_ton`, `total_janjang`, `hari_panen`, `kg_per_tandan` | Histori produksi (FR-RKP-08) |
| PNN-K-03 | `get_production_vs_target` | `kebun?`, `tahun?` | target, aktual, % tercapai | Laporan produksi (FR-LAP-03) |
| PNN-K-04 | `get_harga_tbs_trend` | `start_date`, `end_date`, `kebun?`, `granularity?` | harga realisasi rata-rata tertimbang per bulan | MCP-09 |
| PNN-K-05 | `get_pemeliharaan_vs_rencana` | `start_date`, `end_date`, `kebun?`, `status?` | target, realisasi volume, % tercapai, HK | Realisasi RKB (MCP-12) |

## 5. Integrasi lain

**PNN-INT-01 — Target produksi dari RKAP (B-4, K-22).** Setelah RKAP 2027 *Disahkan*, Aplikasi Panen mengisi tabel
`TargetProduksi` dari tool `barumun-rkap.get_target_produksi` (RKT-02), bukan input manual:
`target_kg` = `bulan[].kg`; `target_harian_kg` = `kg ÷ hari_panen` (dibulatkan). Dijalankan saat versi berlaku berubah
(cek `barumun-rkap.list_versions` harian). Isian manual untuk tahun yang sudah punya RKAP Berlaku dikunci.

**PNN-INT-02 — Penyesuaian data dasar (B-8, IS-13).** Tim Panen menyesuaikan blok BN/JM (saat ini 3 × 2 ha dengan pokok
identik), luas/pokok KP II A dan II C, dan nama blok TBM KP dengan Excel RKAP 2027 sebelum RKAP 2027 disusun di aplikasi.

## 6. Uji penerimaan

1. `list_blok(unit="JM")` hanya mengembalikan blok JM; total luas = Σ blok.
2. `list_hari_libur(tahun=2026)` memuat 2026-03-20 "Cuti Bersama".
3. `list_tarif_pekerjaan(unit="KP")` memuat tarif HK Rp 65.000/hk.
4. `get_realisasi_bulanan(unit="KP", tahun=2026)` bulan 10: `kg_netto` = 332.170 dan `pendapatan_sp` = Rp 1.023.991.940
   (sama dengan `get_production_summary` 1–31 Okt 2026).
5. `get_realisasi_bulanan`: setiap bulan memenuhi `kg_netto = kg_kirim − potongan_kg`; total setahun cocok dengan
   penjumlahan SP PKS di Aplikasi Panen (K-37).
6. Tool baru menolak argumen SQL/teks bebas dan unit tak dikenal (PNN-ERR-01/03).
7. Uji kontrak RKAP (SRS RKAP SRS-50) lulus terhadap server staging.

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-04 | Disunting di tempat (K-37): PNN-T-04 field tambahan `kg_kirim`, `potongan_kg`, `potongan_persen` dari SP PKS; uji 5. |
| 1.0 | 2026-12-02 | Terbit pertama atas permintaan pemilik produk; menggantikan rincian Lampiran B-1..B-4, B-8 SRS RKAP. |
