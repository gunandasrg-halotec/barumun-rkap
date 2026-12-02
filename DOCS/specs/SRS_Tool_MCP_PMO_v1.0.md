# SRS Penambahan Tool MCP — Aplikasi PMO (`barumun-pmo`)

| | |
| :--- | :--- |
| **Versi** | 1.0 |
| **Tanggal** | 2026-12-02 |
| **Aplikasi sasaran** | Server MCP `barumun-pmo` yang **sudah berjalan** di server AWS yang sama dengan RKAP (K-21) dan aplikasi PMO (`barumun-pmo-api`, Laravel). Tidak ada server MCP baru. |
| **Dasar** | PRD RKAP v1.0 FR-RKP-10, FR-RKP-14, §10 · SRS RKAP v1.0 SRS-21 (MCP-10, MCP-11), RKT-03, SRS-30, Lampiran B (B-5..B-7) · K-17, K-24, K-29 (IS-12 → PMO), K-32 |
| **Pemakai** | Aplikasi RKAP (`rkap-api`) |
| **Kondisi awal** | Diperiksa 2026-12-02: tool `list_projects`, `find_tasks`, `budget_vs_realization`, `project_dashboard`, `s_curve`, `progress_entries`, dll. Data WBD di `wbd_versions` (project_id, version_number, status, is_active, is_baseline_revision) dan `wbd_nodes` (parent_node_id, node_type GROUP/ITEM, code, name, unit, volume, rate, planned_cost, start_date, end_date, sort_order); biaya aktual di `actual_cost_transactions`. Satu proyek: *Tanam Ulang Sosa 2026* (93 item, Rp 993.135.930). |

> **Kode**: `PMO-T-xx` tool baru, `PMO-K-xx` kontrak tool yang sudah ada (dibekukan), `PMO-F-xx` fitur aplikasi PMO,
> `PMO-ERR-xx` galat.

## 1. Latar belakang

- RKAP menyalin struktur WBD proyek tanam ulang sebagai templat anggaran (K-24). Tool `find_tasks` hanya mencari per kata
  kunci dan tidak mengembalikan pohon lengkap beserta tarif, sehingga perlu tool pembacaan WBD utuh.
- Realisasi tanam ulang di laporan RKAP diambil dari PMO (K-29). Laporan RKAP bersifat **bulanan**, sedangkan
  `budget_vs_realization` hanya memberi total kumulatif per item.
- Setelah RKAP disahkan, PMO harus dapat **mengimpor** WBD dari RKAP sebagai baseline (FR-RKP-14).

## 2. Ketentuan umum

**PMO-U-01** — Tool ditambahkan ke server `barumun-pmo` yang ada, pola sama dengan tool yang ada; **hanya baca**.
**PMO-U-02** — Argumen `project` menerima id proyek atau nama (boleh sebagian), sama dengan tool yang ada; bila nama cocok
dengan > 1 proyek → PMO-ERR-02.
**PMO-U-03** — Uang dalam Rupiah (2 desimal sesuai kolom `decimal(18,2)`), volume 4 desimal, tanggal `YYYY-MM-DD`.

| Kode | Arti |
| :--- | :--- |
| PMO-ERR-01 | Proyek tidak ditemukan |
| PMO-ERR-02 | Nama proyek ambigu — sebutkan id |
| PMO-ERR-03 | Versi/baseline tidak ditemukan |
| PMO-ERR-04 | Argumen tidak sah |

## 3. Tool baru

### PMO-T-01 — `get_wbd` (RKAP MCP-10, B-5)

**Deskripsi:** Pohon WBD lengkap satu proyek (kelompok → item) dari satu versi.

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `project` | string | ✓ | PMO-U-02 |
| `version` | integer | — | `version_number`; default = versi aktif (`projects.active_wbd_version_id`) |

**Sumber:** `wbd_versions` + `wbd_nodes` (urut `sort_order`).

**Keluaran:**
```json
{ "proyek": { "id": "…", "nama": "Tanam Ulang Sosa 2026" },
  "versi": { "version_number": 10, "status": "APPROVED", "is_active": true },
  "kelompok": [
    { "id": "…", "kode": "I", "nama": "Persiapan areal", "biaya": 232765000,
      "item": [ { "id": "…", "kode": "I.1", "uraian": "Mobilisasi Alat Berat", "satuan": "Lot",
                  "volume": 1, "tarif": 10000000, "biaya": 10000000,
                  "mulai": "2026-07-21", "selesai": "2026-07-22" } ] } ],
  "total": 993135930 }
```
- `kelompok` = node `GROUP` tingkat atas; `item` = node `ITEM` di bawahnya (rekursif bila ada sub-grup: kode tetap
  dipertahankan, sub-grup diratakan dengan `kode` induk).
- `tarif` = `rate`; bila `rate` kosong, `planned_cost ÷ volume`.
- Kode node yang ganda dalam satu versi dilaporkan di `peringatan[]` (lihat PMO-F-03).

### PMO-T-02 — `get_realisasi_biaya_bulanan` (RKAP MCP-11, SRS-30, K-29)

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `project` | string | ✓ | PMO-U-02 |
| `tahun` | integer | ✓ | |
| `per_item` | boolean | — | default `false`; `true` = rincian per kode item |

**Sumber:** `actual_cost_transactions` (tanggal transaksi, nilai) dikaitkan ke `wbd_nodes`.

**Keluaran:**
```json
{ "proyek": "Tanam Ulang Sosa 2026", "tahun": 2026,
  "bulan": [ { "bulan": 7, "realisasi": 125000000,
               "item": [ { "kode": "I.1", "realisasi": 10000000 } ] } ],
  "total": 639643703 }
```
Total tahunan harus sama dengan `budget_vs_realization.total_biaya_realisasi` untuk transaksi tahun itu.

## 4. Kontrak tool yang sudah ada (dibekukan)

| Kode | Tool | Field yang dipakai RKAP |
| :--- | :--- | :--- |
| PMO-K-01 | `list_projects` | id, nama, status |
| PMO-K-02 | `budget_vs_realization` | `total_biaya_rencana`, `total_biaya_realisasi`, `item[].kode`, `biaya_rencana`, `biaya_realisasi` |
| PMO-K-03 | `project_dashboard` | progres fisik & biaya proyek |
| PMO-K-04 | `find_tasks` | `kode`, `satuan`, `volume_rencana`, `biaya_rencana`, `rencana_mulai`, `rencana_selesai` |

Nama tool, argumen, dan field di atas tidak diubah tanpa pemberitahuan ke tim RKAP; penambahan field boleh.

## 5. Fitur aplikasi PMO

**PMO-F-01 — Impor WBD dari RKAP (FR-RKP-14, B-6).** Di aplikasi PMO, Admin Proyek memilih "Impor dari RKAP" pada
proyek. `barumun-pmo-api` memanggil tool `barumun-rkap.get_wbd_proyek` (RKT-03; MCP Streamable HTTP, token
`MCP_AUTH_TOKEN_PMO`) dan membuat **`wbd_versions` baru berstatus DRAFT** (`based_on_version_id` = versi aktif bila ada),
lalu mengikuti alur persetujuan baseline PMO yang sudah ada.
- Pemetaan: kelompok → node `GROUP`, item → node `ITEM`; `code` = kode RKAP (dipertahankan antar revisi agar realisasi
  tetap tersambung); `unit`, `volume`, `rate` = tarif, `planned_cost` = biaya, `start_date`/`end_date` = jadwal RKAP.
- Tabel `projects` ditambah kolom `rkap_proyek_ref` (id proyek RKAP) dan `rkap_versi_kode`.
- Impor ulang setelah revisi RKAP menghasilkan versi baru; item dengan kode sama dipetakan ke node yang sama sehingga
  `actual_cost_transactions` tetap terkait.

**PMO-F-02 — Proyek tanam ulang berikutnya.** Proyek tanam ulang JM 2027 (IS-10) dibuat di PMO dari impor PMO-F-01,
bukan diinput ulang.

**PMO-F-03 — Perbaikan data proyek Sosa 2026 (B-7).** Kode "1.6" → "I.6"; kode I.3 yang dipakai dua item dibedakan;
kelompok IV yang kosong dikonfirmasi (dihapus atau diisi). Dikerjakan sebelum RKAP menyalin WBD sebagai templat.

## 6. Uji penerimaan

1. `get_wbd(project="sosa")` mengembalikan 8 kelompok, 93 item, total Rp 993.135.930, setiap item memuat satuan, volume,
   tarif, dan jadwal.
2. `get_realisasi_biaya_bulanan(project="sosa", tahun=2026)` → Σ bulan = `budget_vs_realization.total_biaya_realisasi`
   (Rp 639.643.703 per 2026-12-02, untuk transaksi 2026).
3. Impor WBD dari RKAP menghasilkan versi DRAFT dengan kode item identik dengan RKAP; impor ulang mempertahankan relasi
   biaya aktual.
4. Tidak ada kode node ganda setelah PMO-F-03.
5. Uji kontrak RKAP (SRS RKAP SRS-50) lulus terhadap server staging.

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-02 | Terbit pertama atas permintaan pemilik produk; menggantikan rincian Lampiran B-5..B-7 SRS RKAP; menambah tool realisasi bulanan. |
