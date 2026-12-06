# SRS Penambahan Tool MCP — Aplikasi PDO (`barumun-pdo`)

| | |
| :--- | :--- |
| **Versi** | 1.0 |
| **Tanggal** | 2026-12-02 |
| **Aplikasi sasaran** | Server MCP `barumun-pdo` yang **sudah berjalan** (`barumun-pdo/apps/mcp`, TypeScript, `@modelcontextprotocol/sdk`, mode stdio/http) di server AWS yang sama dengan RKAP (K-21). Tidak ada server MCP baru. |
| **Dasar** | SRS Penyempurnaan PDO v1.0 §5 (PDO-API-02..06, PDO-MCP-01..05) · SRS RKAP v1.0 SRS-21 (MCP-01..04) · K-03, K-20, K-21, K-28, K-32 |
| **Pemakai** | Aplikasi RKAP (`rkap-api`) |
| **Kondisi awal** | `apps/mcp/src/index.ts` mendaftarkan tool lewat `server.tool(...)` di `registerTools()` dan memanggil REST PDO `/api/v1/...` dengan token akun login. Tool yang ada antara lain `whoami`, `list_units`, `list_pdo`, `pdo_detail`, `category_summary`, `find_expense_items`, `realization_report`, `realization_entries`, `transfer_summary`, `recap`. |

> **Hubungan dokumen.** Endpoint REST yang dipanggil tool (PDO-API-02..06) dan perapian master (PDO-MST) tetap
> diatur di **SRS Penyempurnaan PDO**. Dokumen ini merinci **kontrak tool MCP**-nya. Kode tool memakai kode yang sama
> (`PDO-MCP-xx`) agar tidak ada penomoran ganda.

## 1. Ketentuan umum

**PDO-MCP-U-01** — Tool ditambahkan di `registerTools()` dengan pola yang sama (`server.tool(nama, deskripsi, skema zod,
handler)`), **hanya baca**, memanggil endpoint `/api/v1/integration/*` dan mengembalikan JSON.

**PDO-MCP-U-02 — Akun.** Instans `mcp-pdo` mode http untuk RKAP memakai akun berperan `INTEGRASI_RKAP` (SRS Penyempurnaan
PDO PDO-ROL-02) dan token `MCP_AUTH_TOKEN` khusus RKAP (PDO-MCP-05).

**PDO-MCP-U-03 — Angka.** Uang Rupiah bulat (integer), tanpa format teks. Nilai tidak ada → `null`.

**PDO-MCP-U-04 — Galat.** Galat REST PDO diteruskan sebagai `isError` dengan pesan; 403 → "Akun integrasi tidak berhak"
(ERR-INT-01).

## 2. Tool baru

### PDO-MCP-01 — `list_estates` (RKAP MCP-02)

**Argumen:** tidak ada. **Memanggil:** `GET /api/v1/integration/estates` (PDO-API-02).

**Keluaran:**
```json
{ "kebun": [ { "id": "…", "code": "KP", "name": "Kota Pinang",
               "units": [ { "id": "…", "code": "KP", "name": "Kota Pinang", "is_active": true },
                          { "id": "…", "code": "KP-Ternak", "name": "Ternak Kota Pinang", "is_active": true } ] },
             { "id": "…", "code": "BN", "name": "Binanga",
               "units": [ { "id": "…", "code": "BN", "name": "Binanga", "is_active": true } ] },
             { "id": "…", "code": "JM", "name": "Janji Matogu",
               "units": [ { "id": "…", "code": "JM", "name": "Janji Matogu", "is_active": true } ] } ] }
```

Kebun = lokasi fisik yang beranggaran sendiri (K-38); Janji Matogu kebun tersendiri, bukan unit kedua Binanga.

### PDO-MCP-02 — `list_subcategories` (RKAP MCP-03)

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `include_inactive` | boolean | — | default `false` |

**Memanggil:** `GET /api/v1/integration/subcategories` (PDO-API-03).

**Keluaran:** `{ "subkategori": [ { "id": "…", "code": "BUL-BNT", "name": "BANTUAN", "category": { "id": "…", "code": "BUL", "name": "BIAYA UMUM" }, "is_active": true, "item_count": 6 } ] }`

### PDO-MCP-03 — `budget_usage` (RKAP MCP-04)

| Argumen | Tipe | Wajib | Keterangan |
| :--- | :--- | :---: | :--- |
| `year` | integer | ✓ | 1900–9999 |
| `units` | string[] (uuid unit PDO) | ✓ | 1–100 unit |
| `month_from` | integer | ✓ | 1–12 |
| `month_to` | integer | ✓ | ≥ `month_from` |

**Memanggil:** `GET /api/v1/integration/budget-usage` (PDO-API-04). Definisi angka = **PDO-API-05** (diajukan, final,
realisasi; tanpa potongan, pengembalian dana, item sistem, dan kategori yang dikecualikan; PDO Tambahan yang sudah
digabung tidak dihitung dua kali).

**Keluaran:**
```json
{ "year": 2027, "rows": [ { "unit_id": "…", "unit_code": "JM", "subcategory_id": "…", "month": 3,
                             "diajukan": 12500000, "final": 12500000, "ditransfer": 11000000, "realisasi": 10800000 } ] }
```
Per unit — BN dan JM tidak pernah digabung (K-34), dan sejak K-38 keduanya memang kebun yang berbeda. Field `ditransfer` (penambahan field, PDO-API-05) = dana yang
sudah ditransfer HO ke kebun untuk baris PDO tersebut; bisa lebih kecil dari `final`.

### PDO-MCP-04 — `list_roles` (PRD §10)

**Argumen:** tidak ada. **Memanggil:** `GET /api/v1/integration/roles` (PDO-API-06).
**Keluaran:** `{ "roles": [ { "code": "DIREKTUR_OPERASIONAL", "name": "Direktur Operasional" } ] }`

## 3. Kontrak tool yang sudah ada (dibekukan)

| Kode | Tool | Field yang dipakai RKAP |
| :--- | :--- | :--- |
| PDO-MCP-K-01 | `list_units` (RKAP MCP-01) | `id`, `code`, `name`, `is_active` |
| PDO-MCP-K-02 | `whoami` | identitas akun integrasi (uji koneksi) |

Nama tool, argumen, dan field di atas tidak diubah tanpa pemberitahuan ke tim RKAP; penambahan field boleh.

## 4. Di luar MCP

Penyegaran akses pengguna RKAP (`PDO-API-08 GET /integration/users/{id}/access`) dan login RKAP (`PDO-API-01 whoami`)
adalah **REST**, bukan tool MCP, karena menyangkut identitas per pengguna (SRS RKAP SRS-05). Diatur di SRS Penyempurnaan PDO.

## 5. Uji penerimaan

1. `list_estates` → Kota Pinang = {KP, KP-Ternak}, Binanga = {BN}, Janji Matogu = {JM}, Sosa = {SS, SS-RPL},
   Head Office = {HO} — sesuai K-38.
2. `list_subcategories` memuat sub-kategori hasil perapian master (PDO-MST-01/02) setelah migrasi dijalankan.
3. `budget_usage` untuk satu unit & bulan uji = total baris PDO bulanan + Tambahan aktif (tanpa potongan, tanpa PHD);
   `ditransfer` = total `transfer_summary` (bagian sudah ditransfer) PDO final pada unit & bulan yang sama, dan ≤ `final`.
4. Akun `INTEGRASI_RKAP` mendapat 403 pada setiap endpoint tulis; tool baru tidak menerima argumen di luar skema.
5. Uji kontrak RKAP (SRS RKAP SRS-50) lulus terhadap server staging.

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-06 | Disunting di tempat (**K-38**): contoh keluaran `list_estates` dan uji penerimaan 1 memakai kebun = lokasi fisik — Janji Matogu kebun tersendiri, `KP-Ternak` unit di Kebun Kota Pinang. |
| 1.0 | 2026-12-04 | Disunting di tempat: PDO-MCP-03 `budget_usage` menambah field `ditransfer` (Serapan vs PDO, FR-LAP-02). |
| 1.0 | 2026-12-02 | Terbit pertama atas permintaan pemilik produk; merinci kontrak tool PDO-MCP-01..04 dari SRS Penyempurnaan PDO. |
