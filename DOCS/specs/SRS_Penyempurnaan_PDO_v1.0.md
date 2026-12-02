# SRS Penyempurnaan PDO — untuk Integrasi Aplikasi RKAP

| | |
| :--- | :--- |
| **Versi** | 1.0 (BASELINE — turunan PRD RKAP v1.0) |
| **Tanggal** | 2026-11-27 |
| **Pemilik dokumen** | Arsitek / BA — PT Halotec Indonesia |
| **Aplikasi sasaran** | PDO — repo `barumun-pdo` (`apps/api` Laravel 13, `apps/web` React 19, `apps/mcp` TypeScript) |
| **Dasar** | `product/PRD_Barumun_RKAP_v1.0.md` §4, §9.6, §10, Lampiran A, IS-09, IS-10, IS-14; keputusan K-01, K-03, K-04, K-13, K-14, K-15, K-20, K-21, K-26 |
| **Dokumen pasangan** | `specs/SRS_Barumun_RKAP_v1.0.md` |
| **Kondisi awal** | Dari kode `barumun-pdo` per 2026-11-26 (`handover/Konteks_Aplikasi_PDO_untuk_RKAP_2026-11-26.md`), bukan dari dokumen `docs/` PDO yang sudah tidak selaras |

> **Konvensi kode.** `PDO-<GRUP>-<nn>`; grup: `ROL` peran, `KBN` kebun, `MST` master biaya, `API` endpoint,
> `MCP` tool MCP, `PGU` pengecekan pagu, `ENT` tabel/kolom, `ERR` galat. Rujukan ke SRS RKAP memakai kode aslinya
> (`RKT-01`, `MCP-04`, …).
>
> **Aturan keselarasan.** Setiap perubahan di repo `barumun-pdo` yang berasal dari dokumen ini mencantumkan kode
> `PDO-…` pada PR dan memperbarui dokumentasi PDO terkait. Dokumen ini tidak mengubah perilaku PDO di luar yang
> tertulis.

---

## 1. Ringkasan perubahan

| No. PRD §10 | Kode | Perubahan | Prioritas | Diperlukan sebelum |
| :--- | :--- | :--- | :--- | :--- |
| 1 | PDO-ROL-01 | Peran `DIREKTUR_OPERASIONAL` | P1 | Uji persetujuan RKAP |
| — | PDO-ROL-02 | Peran layanan `INTEGRASI_RKAP` (baca semua unit, tanpa aksi) | P1 | Integrasi MCP |
| 6 | PDO-KBN-01..03 | Entitas **kebun** pengelompok unit | P1 | Laporan per kebun RKAP |
| 2 | PDO-MST-01..09 | Perapian master biaya (K-04, IS-14) | P1 | Impor RKAP 2027 |
| 3, 4 | PDO-API-01..05, PDO-MCP-01..04 | Endpoint integrasi + tool MCP baru | P1 | Integrasi RKAP |
| 5 | PDO-PGU-01..10 | Pengecekan pagu RKAP di form PDO & PDO Tambahan | P2 | Pemakaian RKAP 2027 Berlaku |

Urutan kerja yang disarankan: ROL → KBN → MST → API/MCP → PGU (dinyalakan setelah RKAP 2027 *Disahkan*).

---

## 2. Peran (PDO-ROL)

**PDO-ROL-01 — `DIREKTUR_OPERASIONAL`.** Migrasi seed menambah baris `roles` (`code = DIREKTUR_OPERASIONAL`,
`name = Direktur Operasional`). Di PDO peran ini **hanya baca** seluruh unit (dasbor, laporan) dan tidak masuk rantai
persetujuan PDO; tujuannya agar pengguna dapat login ke RKAP dengan akun PDO sebagai penyetuju RKAP (PRD §4, K-15).
Middleware dan kebijakan (`Policy`) yang memeriksa daftar peran lintas unit diperbarui agar mengenal peran ini.

**PDO-ROL-02 — `INTEGRASI_RKAP`.** Peran akun layanan: baca semua unit lewat `/api/v1/integration/*` dan endpoint
baca yang dipakai MCP; semua aksi tulis/approval ditolak (403). Satu akun dengan peran ini dipakai oleh
`mcp-pdo` mode http (menggantikan akun pengguna biasa) dan oleh `rkap-api` untuk PDO-API-01. Akun tidak muncul
sebagai pilihan penyetuju dan tidak menerima notifikasi WA.

---

## 3. Kebun (PDO-KBN) — K-14

**PDO-KBN-01 — Tabel `estates`.**

| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | uuid | |
| `company_id` | uuid FK `companies` | |
| `code` | varchar(10) unik per company | `KP`, `BNG`, `SS`, `HO` |
| `name` | varchar(255) | Kota Pinang, Binanga, Sosa, Head Office |
| `is_active` | bool | |
| `timestamps` | | |

Kolom baru `plantation_units.estate_id` (uuid FK `estates`, wajib setelah seed). Seed awal:

| Kebun | Unit |
| :--- | :--- |
| Kota Pinang (`KP`) | KP |
| Binanga (`BNG`) | BN, JM |
| Sosa (`SS`) | SS, SS-RPL |
| Head Office (`HO`) | HO |

Unit proyek tanam ulang baru (mis. `JM-RPL`, IS-10) dibuat di kebun lokasinya (K-17).

**PDO-KBN-02 — Tidak mengubah `linked_unit_id`.** Kolom `linked_unit_id` dan perilaku `EnsureUnitAccess` tetap.
`estate_id` adalah dimensi pelaporan & pengelompokan, bukan aturan akses.

**PDO-KBN-03 — Akses Kerani/Asisten Binanga atas JM (evaluasi PRD §10 butir 6).** Diusulkan pengaturan opsional
`estates.shared_unit_access` (bool, default `false`). Bila `true`, pengguna KERANI/ASISTEN_KEBUN yang terikat ke salah
satu unit kebun itu dapat mengakses semua unit kebun tersebut (seperti `linked_unit_id`, tapi dua arah). Anggaran,
PDO, dan pagu tetap per unit. **Keputusan menyalakan untuk Binanga menunggu pemilik produk** (saat ini dijalankan
dengan akun terpisah "Aswan" dan "Aswan JM"); implementasi kolom tetap dikerjakan agar keputusan cukup lewat setelan.

Layar admin Unit Kebun PDO: tambah kolom & pilihan Kebun; layar admin baru Kebun (CRUD sederhana, ADMIN).

---

## 4. Perapian master biaya (PDO-MST) — K-04, IS-14

Tujuan: setiap baris RKAP dapat dipetakan ke **satu** sub-kategori PDO yang tepat, sehingga pagu per sub-kategori
(K-03) bermakna. Kondisi saat ini dibaca lewat MCP `barumun-pdo.find_expense_items` (2026-11-27).

| Kode | Perubahan | Rincian |
| :--- | :--- | :--- |
| PDO-MST-01 | Sub-kategori baru di BIAYA UMUM (`BUL`) | `JJU` JALAN, JEMBATAN & SALURAN AIR UTAMA · `ATK` PERLENGKAPAN, PERALATAN KECIL & ATK · `PJK` PAJAK · `PNR` PENERANGAN · `AIR` AIR — masing-masing dengan item sesuai templat biaya umum kelompok 6, 7, 9, 11, 12 (`data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx`) |
| PDO-MST-02 | Sub-kategori baru `KARYAWAN › BPJS` (`BKR-BPJ`) | Item `BUL-BNT-012 BPJS KARYAWAN` dipindah ke sub-kategori ini dan dikodekan ulang `BKR-BPJ-001`; tambah item BPJS KETENAGAKERJAAN dan BPJS KESEHATAN bila dipisah oleh keuangan |
| PDO-MST-03 | Satukan perjalanan dinas | Item `BUL-OPR-001 BIAYA PERJALANAN DINAS` dipindah ke `ANGKUTAN, PERJALANAN, DAN PENGINAPAN`; sub-kategori `OPERASIONAL` dinonaktifkan bila kosong |
| PDO-MST-04 | Operator genset | `BUL-BPR-001 OPERATOR GENSET` dipindah ke `PENERANGAN` (`BUL-PNR`) |
| PDO-MST-05 | Salah ketik | `PEMLIHARAAN RUMAH` → `PEMELIHARAAN RUMAH`; `PEMELIHARAAN KANTOR & BANGUNAAN` → `… BANGUNAN` |
| PDO-MST-06 | Kode tidak sesuai induk | Mis. `BUL-CSR-001` (kategori LLN), `PBB-PNN-014` (kategori PANEN): kode diganti mengikuti kategori induk; kode lama dicatat di `notes` |
| PDO-MST-07 | Nama ganda | Mis. "PERALATAN KANTOR" ×2, "PANCANG TANAM" ×2: digabung atau dibedakan namanya sesuai keputusan tim keuangan |
| PDO-MST-08 | Pemetaan kanonik | Hasil akhir dipublikasikan sebagai dataset kanonik `DOCS/data/pemetaan_subkategori_rkap_pdo.csv` (versi di dalam file): `pusat_biaya_rkap, kelompok_rkap, subkategori_code, subkategori_name`. RKAP memakai dataset ini sebagai default `subkategori_ref` |
| PDO-MST-09 | Laporan sebelum/sesudah | Skrip menghasilkan daftar setiap perubahan (item, kategori/sub-kategori lama → baru) untuk disetujui tim keuangan sebelum dijalankan |

**PDO-MST-10 — Cara menjalankan.**
- Perubahan dilakukan dengan **migrasi data idempoten** (`php artisan pdo:rapikan-master --dry-run|--apply`), bukan lewat
  layar, agar dapat diulang di staging dan produksi. Setiap perubahan dicatat di `audit_logs`.
- Item **dipindah** (ubah `subcategory_id`), tidak diganti item baru, sehingga `pdo_details.expense_item_id` lama tetap
  menunjuk item yang sama dan riwayat tidak terputus. Konsekuensi: laporan per sub-kategori untuk bulan lampau ikut
  mengikuti struktur baru — diumumkan ke pengguna laporan sebelum dijalankan.
- Item yang dipakai template rutin (`is_routine`, `routine_plantation_unit_ids`) tetap rutin setelah dipindah.
- Dijalankan sebelum impor RKAP 2027 (SRS RKAP SRS-29), karena impor mengisi sub-kategori default dari PDO-MST-08.

---

## 5. Endpoint dan tool MCP integrasi (PDO-API, PDO-MCP)

Semua endpoint baru berada di bawah `/api/v1/integration`, hanya baca, memakai respons standar PDO, dan hanya
dapat diakses peran `INTEGRASI_RKAP`, `ADMIN`, `MANAJER_KEUANGAN`, `DIREKTUR_KEUANGAN`, `DIREKTUR_OPERASIONAL` —
kecuali PDO-API-01 yang dapat dipanggil semua pengguna terautentikasi.

| Kode | Metode & path | Isi jawaban | Rujukan |
| :--- | :--- | :--- | :--- |
| PDO-API-01 | `GET /integration/whoami` | `{id, name, email, role_code, unit_ids[], unit_codes[], estate_codes[], is_active}` — unit termasuk `linked_unit_id` (dan unit sekebun bila PDO-KBN-03 aktif) | SRS RKAP SRS-05 (login RKAP) |
| PDO-API-02 | `GET /integration/estates` | `[{id, code, name, units: [{id, code, name, is_active}]}]` | MCP-02 |
| PDO-API-03 | `GET /integration/subcategories?include_inactive=` | `[{id, code, name, category: {id, code, name}, is_active, item_count}]` | MCP-03 |
| PDO-API-04 | `GET /integration/budget-usage?year=&units[]=&month_from=&month_to=` | `[{unit_id, unit_code, subcategory_id, month, diajukan, final, realisasi}]` (PDO-API-05) | MCP-04, BR-PGU-01 |
| PDO-API-05 | — (definisi) | lihat di bawah | |
| PDO-API-06 | `GET /integration/roles` | `[{code, name}]` | PRD §10 "daftar peran" |
| PDO-API-08 | `GET /integration/users/{id}/access` (hanya `INTEGRASI_RKAP`) | `{id, name, email, role_code, unit_ids[], unit_codes[], estate_codes[], is_active}` untuk pengguna tertentu — dipakai RKAP menyegarkan peran & cakupan tiap 60 menit tanpa menyimpan token pengguna | SRS RKAP SRS-05 langkah 4, JOB-03 (K-28) |

**PDO-API-05 — Definisi angka `budget-usage`** (harus identik dengan perhitungan *terpakai* PDO-PGU-03):
- `diajukan` = Σ `pdo_details.amount` dari `pdo_headers` berstatus `submitted`, `reviewed_asisten`,
  `in_review_manager`, `in_review_direktur`, `final`, `closed` **ditambah** Σ `pdo_supplementary_details.amount` dari
  `pdo_supplementary_headers` berstatus `submitted` … `in_review_direktur` (belum digabung). PDO Tambahan yang sudah
  `final_merged` sudah ada di `pdo_details` (`source_pdo_supplementary_id`) sehingga tidak dihitung dua kali.
- `final` = bagian `diajukan` yang header-nya `final`/`closed` (dan Tambahan `final_merged`).
- `realisasi` = Σ nilai `realization_entries` per item → sub-kategori, per bulan periode PDO.
- Dikecualikan: item `is_deduction` (potongan panjar), `is_fund_return`, dan kategori yang dikecualikan dari pagu
  (PDO-PGU-09). Dikelompokkan per `expense_items.subcategory_id` saat ini.

**PDO-MCP-01..04 — Tool tambahan di server `barumun-pdo` MCP yang sudah berjalan** (kontrak argumen & keluaran lengkap: `specs/SRS_Tool_MCP_PDO_v1.0.md`) (`apps/mcp`; tidak ada server MCP
baru — cukup menambah tool dengan pola yang sama dan men-deploy ulang server yang ada; hanya memanggil API di atas):

| Kode | Tool | Argumen | Memanggil |
| :--- | :--- | :--- | :--- |
| PDO-MCP-01 | `list_estates` | — | PDO-API-02 |
| PDO-MCP-02 | `list_subcategories` | `include_inactive?` | PDO-API-03 |
| PDO-MCP-03 | `budget_usage` | `year`, `units?[]`, `month_from?`, `month_to?` | PDO-API-04 |
| PDO-MCP-04 | `list_roles` | — | PDO-API-06 |

**PDO-MCP-05 — Hosting (K-21).** `mcp-pdo` dijalankan mode `http` di server AWS yang sama dengan RKAP (Docker Compose
yang sudah ada di `apps/mcp`), memakai akun `INTEGRASI_RKAP` (PDO-ROL-02). `MCP_AUTH_TOKEN` khusus untuk RKAP;
token berbeda bila klien lain (mis. Claude) juga memakai server ini.

---

## 6. Pengecekan pagu RKAP (PDO-PGU) — FR-PDO-03/04/05, BR-PGU-01..04

### 6.1 Sumber pagu

**PDO-PGU-01 — Klien `barumun-rkap`.** Service baru `App\Services\RkapBudgetService` di `apps/api` memanggil tool
`barumun-rkap.get_pagu` (SRS RKAP RKT-01) lewat JSON-RPC Streamable HTTP dengan `RKAP_MCP_URL` dan
`RKAP_MCP_TOKEN`. Batas waktu 2 detik; hasil di-cache Redis 5 menit per (unit, tahun). Tidak ada salinan tabel
anggaran RKAP di database PDO (K-01) selain snapshot pemeriksaan PDO-PGU-05.

### 6.2 Perhitungan

**PDO-PGU-02 — Satuan pemeriksaan.** Per dokumen (PDO bulanan atau PDO Tambahan) × sub-kategori PDO yang muncul
di baris dokumen. Periode = `period_year`, `period_month` dokumen.

**PDO-PGU-03 — Angka.**
```
pagu_sd_bulan   = Σ pagu bulan 1..period_month           (dari RKT-01)
pagu_setahun    = Σ pagu 12 bulan
terpakai_lain   = angka "diajukan" PDO-API-05 untuk unit, sub-kategori, tahun, bulan ≤ period_month,
                  TIDAK termasuk dokumen yang sedang diperiksa
nilai_dokumen   = Σ amount baris dokumen pada sub-kategori itu (tanpa item yang dikecualikan)
terpakai        = terpakai_lain + nilai_dokumen
sisa_sd_bulan   = pagu_sd_bulan − terpakai
```
Untuk pemeriksaan batas setahun dipakai `terpakai_tahun = Σ "diajukan" seluruh bulan tahun itu (kecuali dokumen) + nilai_dokumen`.

**PDO-PGU-04 — Status per sub-kategori.**

| Status | Kondisi | Akibat |
| :--- | :--- | :--- |
| `aman` | terpakai ≤ pagu_sd_bulan | — |
| `melampaui_bulan` | pagu_sd_bulan < terpakai dan terpakai_tahun ≤ pagu_setahun | Boleh diajukan dengan **justifikasi wajib** (≥ 10 karakter) per sub-kategori (BR-PGU-02) |
| `melampaui_tahun` | terpakai_tahun > pagu_setahun | **Tidak dapat diajukan** (BR-PGU-03); pesan menyarankan revisi RKAP |
| `di_luar_rkap` | sub-kategori tidak punya pagu untuk unit itu (pagu = 0) | Diperlakukan sebagai pelampauan dengan pagu 0 (FR-PDO-05) → `melampaui_tahun` bila nilai > 0 |
| `tidak_tersedia` | RKAP tidak dapat dihubungi, batas waktu, atau belum ada versi Berlaku | Tidak memblokir; ditandai di dokumen dan di setiap tahap approval (NFR-06) |

### 6.3 Penyimpanan

**PDO-PGU-05 — Tabel `pdo_budget_checks` (PDO-ENT-01).**

| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | uuid | |
| `document_type` | varchar(20) | `pdo` / `pdo_supplementary` |
| `document_id` | uuid | `pdo_headers.id` / `pdo_supplementary_headers.id` |
| `plantation_unit_id` | uuid FK | |
| `subcategory_id` | uuid FK `expense_subcategories` | |
| `period_year`, `period_month` | smallint | |
| `rkap_version_id`, `rkap_version_code` | varchar | dari RKT-01 (`null` bila `tidak_tersedia`) |
| `pagu_sd_bulan`, `pagu_setahun`, `terpakai_lain`, `nilai_dokumen`, `terpakai_tahun` | bigint | |
| `status` | varchar(20) | PDO-PGU-04 |
| `justification` | text null | wajib bila `melampaui_bulan` |
| `is_current` | bool | `true` untuk pemeriksaan pengajuan terakhir |
| `checked_at`, `checked_by` | | |

Satu set baris dibuat setiap kali dokumen **diajukan** (submit). Bila dokumen ditolak lalu diajukan ulang, set lama
diberi `is_current = false` dan set baru dibuat — riwayat tetap ada (BR-PGU-04).

### 6.4 Perilaku layar dan alur

**PDO-PGU-06 — Form PDO bulanan & PDO Tambahan (KERANI).** Panel "Anggaran RKAP" per sub-kategori yang ada di
dokumen: anggaran s.d. bulan, terpakai (termasuk dokumen ini), sisa, anggaran setahun, status berwarna. Dihitung ulang
saat baris berubah (debounce 1 detik, memanggil endpoint pratinjau PDO-API-07). Kolom justifikasi muncul per
sub-kategori berstatus `melampaui_bulan`. Tombol Ajukan dinonaktifkan bila ada `melampaui_tahun` atau justifikasi
wajib kosong. Acuan tampilan: mockup RKAP layar *Form PDO + Pagu* (`#/pdo`).

**PDO-PGU-07 — Endpoint.**
- `PDO-API-07` `POST /api/v1/pdo/{pdo}/budget-check/preview` dan `POST /api/v1/pdo-supplementary/{id}/budget-check/preview`
  — menghitung tanpa menyimpan.
- Endpoint submit PDO bulanan dan PDO Tambahan yang ada memanggil `RkapBudgetService::enforce()`
  sebelum mengubah status: menolak dengan `ERR-PGU-01/02`, atau menyimpan PDO-PGU-05 lalu melanjutkan alur yang ada.
  Pemeriksaan dan perubahan status dalam satu transaksi.

**PDO-PGU-08 — Approval.** Di setiap tahap (Asisten, Manajer Kebun & Manajer Keuangan paralel, Direktur Keuangan)
ditampilkan tabel pemeriksaan `is_current`: sub-kategori, pagu s.d. bulan, terpakai, besaran pelampauan, justifikasi,
versi RKAP, dan penanda `tidak_tersedia`. Penyetuju tidak mengubah justifikasi; penolakan mengikuti alur yang ada.
Riwayat approval (`pdo_approval_logs`) tidak berubah strukturnya. Notifikasi WA ke penyetuju menyebut "melampaui
anggaran RKAP" bila ada status `melampaui_bulan`.

**PDO-PGU-09 — Pengecualian.** Tidak diperiksa: item `is_deduction`, `is_fund_return`, `is_system`, dan kategori dalam
setelan `rkap_budget_check_excluded_categories` (default `["PHD"]` — Pembayaran Hutang Dagang tidak dianggarkan di
RKAP v1.0, IS-09).

**PDO-PGU-10 — Setelan & peluncuran.** `system_settings`:
`rkap_budget_check_enabled` (bool, default `false`), `rkap_budget_check_start_period` (`2027-01`),
`rkap_budget_check_excluded_categories`. Pengecekan hanya untuk dokumen dengan periode ≥ start period. Dinyalakan
MANAJER_KEUANGAN setelah RKAP 2027 *Disahkan*. Laporan "Over Budget" PDO yang ada (realisasi > transfer) tetap,
ditambah laporan baru **"Pelampauan Anggaran RKAP"** (daftar pemeriksaan `melampaui_bulan`/`tidak_tersedia` per unit &
periode, dengan justifikasi).

---

## 7. Kode galat

| Kode | HTTP | Arti |
| :--- | :--- | :--- |
| ERR-PGU-01 | 422 | Ada sub-kategori melampaui anggaran setahun RKAP — pengajuan ditolak |
| ERR-PGU-02 | 422 | Justifikasi wajib untuk sub-kategori yang melampaui anggaran s.d. bulan |
| ERR-PGU-03 | 200 (peringatan) | Anggaran RKAP tidak tersedia — pengajuan diteruskan tanpa pemeriksaan |
| ERR-INT-01 | 403 | Peran tidak berhak memanggil endpoint integrasi |
| ERR-MST-01 | 409 | Perapian master: item dipakai pada PDO berstatus draf yang sedang dikunci (jalankan ulang setelah dirilis) |

---

## 8. Uji & kriteria penerimaan

1. **Peran:** akun `DIREKTUR_OPERASIONAL` dapat login PDO (baca) dan RKAP; tidak muncul di rantai approval PDO.
   Akun `INTEGRASI_RKAP` mendapat 403 pada setiap endpoint tulis.
2. **Kebun:** `list_estates` mengembalikan Binanga = {BN, JM}, Sosa = {SS, SS-RPL}; akses Kerani tidak berubah
   selama `shared_unit_access = false`.
3. **Master:** laporan `--dry-run` disetujui keuangan; setelah `--apply`, semua kelompok templat biaya umum dan
   baris Lampiran A PRD terpetakan ke satu sub-kategori aktif; PDO lama tetap dapat dibuka dan totalnya tidak berubah.
4. **budget_usage:** untuk satu unit & bulan uji, `diajukan` = total baris PDO bulanan + Tambahan aktif (tanpa
   potongan, tanpa PHD) dan tidak menghitung Tambahan `final_merged` dua kali.
5. **Pagu:** dengan pagu uji Rp 10 jt s.d. bulan dan Rp 50 jt setahun — pengajuan Rp 9 jt → `aman`; Rp 12 jt tanpa
   justifikasi → ERR-PGU-02, dengan justifikasi → diajukan dan tampil di approval; total tahun Rp 51 jt → ERR-PGU-01;
   sub-kategori tanpa pagu → ditolak (FR-PDO-05); RKAP dimatikan → diajukan dengan penanda `tidak_tersedia` dalam
   < 3 detik.
6. **Snapshot:** setelah RKAP direvisi, pemeriksaan PDO lama tetap menunjukkan versi & angka saat diajukan.

---

## 9. Ketertelusuran

| PRD / SRS RKAP | SRS PDO |
| :--- | :--- |
| PRD §4 peran Direktur Operasional, K-15 | PDO-ROL-01 |
| K-20/K-21 akun baca MCP | PDO-ROL-02, PDO-MCP-05 |
| K-14, PRD §10 butir 6, FR-DAT-01 | PDO-KBN-01..03, PDO-API-02, PDO-MCP-01 |
| K-04, Lampiran A, IS-14, K-26/27 | PDO-MST-01..10 |
| FR-PDO-02, BR-PGU-01, SRS RKAP MCP-04 | PDO-API-04/05, PDO-MCP-03 |
| SRS RKAP SRS-05 (login) | PDO-API-01 |
| SRS RKAP SRS-05 langkah 4, JOB-03 (penyegaran akses) | PDO-API-08 |
| SRS RKAP MCP-03, FR-RKP-05 | PDO-API-03, PDO-MCP-02 |
| FR-PDO-03, BR-PGU-02/03 | PDO-PGU-04, -06, -07 |
| FR-PDO-04, BR-PGU-04 | PDO-PGU-05, -08 |
| FR-PDO-05 | PDO-PGU-04 (`di_luar_rkap`) |
| NFR-06 | PDO-PGU-01 (batas waktu), PDO-PGU-04 (`tidak_tersedia`) |
| IS-09 | PDO-PGU-09 |
| IS-10 | PDO-KBN-01 (unit RPL baru di kebun lokasi) |

## 10. Isu terbuka khusus PDO

| Kode | Isu | Usulan |
| :--- | :--- | :--- |
| IS-PDO-01 | Menyalakan `shared_unit_access` untuk Binanga (PDO-KBN-03)? | Menunggu pemilik produk; sementara akun terpisah per unit |
| IS-PDO-02 | Nama/kode akhir sub-kategori baru dan penggabungan nama ganda (PDO-MST-01/07) | Ditetapkan tim keuangan saat meninjau laporan `--dry-run` |
| IS-PDO-03 | Sub-kategori tanpa pagu langsung diblokir (FR-PDO-05) bisa menghambat bulan-bulan awal bila pemetaan belum sempurna | Uji coba 1 bulan dengan `rkap_budget_check_enabled` hanya untuk satu unit (KP) sebelum semua unit |

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-02 | Disunting di tempat (K-28, K-32): PDO-API-08 penyegaran akses pengguna untuk RKAP; PDO-MCP-01..04 ditegaskan sebagai tool tambahan di server MCP PDO yang sudah berjalan. |
| 1.0 | 2026-11-27 | Terbit pertama, diturunkan dari PRD RKAP v1.0 atas instruksi pemilik produk. |
