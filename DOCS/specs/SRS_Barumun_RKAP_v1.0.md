# SRS — Aplikasi RKAP PT Barumun Palma Nauli

| | |
| :--- | :--- |
| **Versi** | 1.0 (BASELINE — turunan PRD v1.0) |
| **Tanggal** | 2026-11-27 |
| **Pemilik dokumen** | Arsitek / BA — PT Halotec Indonesia |
| **Dasar** | `product/PRD_Barumun_RKAP_v1.0.md`, `design/mockup/index.html` (v0.1), `decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` (K-01 s.d. K-32) |
| **Dokumen pasangan** | `specs/SRS_Penyempurnaan_PDO_v1.0.md` — perubahan yang harus dikerjakan di aplikasi PDO |
| **Pembaca** | Tim backend (Laravel), tim web (React), tim MCP, QA, tim PDO/Panen/PMO untuk bagian integrasi |

> **Konvensi kode.** `SRS-<nn>` ketentuan umum, `ENT-<nn>` entitas, `API-<nn>` endpoint REST, `MCP-<nn>` pemakaian
> tool MCP aplikasi lain, `RKT-<nn>` tool MCP yang disediakan RKAP (`barumun-rkap`), `CALC-<nn>` algoritma mesin hitung,
> `ERR-<GRUP>-<nn>` kode galat, `JOB-<nn>` tugas latar. Kode PRD (`FR-`, `BR-`, `NFR-`, `IS-`, `K-`) dirujuk apa adanya.
> Kode tidak dinomori ulang di revisi berikutnya (README §3 butir 8).
>
> **Aturan keselarasan (NFR-09, K-40).** Mockup adalah acuan utama: perubahan dimulai dari mockup, lalu PRD dan SRS ini
> disesuaikan mengikutinya. Bila SRS dan mockup berbeda, SRS diselaraskan ke mockup (SRS tetap acuan detail teknis yang
> tidak tergambar di mockup). Kode program merujuk kode `FR-/BR-/CALC-/API-` yang diimplementasikan (komentar atau
> nama test). Perilaku yang tidak tertulis di mockup/PRD/SRS tidak boleh dibuat di kode; temuan ditulis di `issues/` lebih dulu.

---

## 1. Pendahuluan

### 1.1 Tujuan
Dokumen ini menerjemahkan PRD v1.0 dan mockup v0.1 menjadi spesifikasi teknis yang dapat langsung
diimplementasikan: arsitektur, model data, mesin hitung, API, integrasi MCP, impor Excel, alur persetujuan,
laporan, dan kriteria penerimaan.

### 1.2 Cakupan
Aplikasi web RKAP (repositori terpisah — K-01) beserta MCP server `barumun-rkap`. Perubahan yang harus dikerjakan
di aplikasi PDO ada di SRS Penyempurnaan PDO. Perubahan kecil yang dibutuhkan dari Aplikasi Panen dan Aplikasi PMO
dicantumkan di **Lampiran B** sebagai permintaan perubahan (tidak ada SRS terpisah untuk keduanya — README §2).

### 1.3 Di luar cakupan
Sesuai PRD §3: RKH, transaksi PDO, akuntansi, penggajian, manajemen pengguna. RKAP tidak menulis data ke
aplikasi lain; satu-satunya arah keluar adalah tool baca `barumun-rkap` yang dipanggil PDO, Panen, dan PMO.

---

## 2. Arsitektur

### 2.1 Komponen

```
                     ┌──────────────── Server AWS (satu host, K-21 / NFR-10) ────────────────┐
 Browser ── HTTPS ──▶│ reverse proxy (TLS)                                                    │
                     │   ├─ rkap-web   React 19 + Vite + TypeScript + Tailwind (statis)       │
                     │   ├─ rkap-api   Laravel 13 / PHP 8.4  ── PostgreSQL 15 (db rkap)       │
                     │   │               │  Redis (cache, antrean)   S3 (berkas impor/ekspor) │
                     │   │               └─ McpClient ──▶ mcp-pdo / mcp-panen / mcp-pmo /     │
                     │   │                                 mcp-mekari   (Streamable HTTP)      │
                     │   └─ mcp-rkap   Node/TypeScript, MCP Streamable HTTP ──▶ rkap-api       │
                     └────────────────────────────────────────────────────────────────────────┘
```

**SRS-01 — Tumpukan teknologi (NFR-01).** Sama dengan PDO: Laravel 13 (PHP 8.4), React 19 + Vite + TypeScript +
Tailwind, PostgreSQL 15, Redis, S3, Laravel Sanctum, GitHub Actions → AWS. Monorepo `apps/api`, `apps/web`,
`apps/mcp` mengikuti struktur repo PDO.

**SRS-02 — Pola kode.** Controller tipis → Service (logika bisnis) → Model; Form Request untuk validasi; satu
`AuditLog::append()`; respons standar `{ "success": true, "data": …, "message": … }` dan
`{ "success": false, "error": { "code": "ERR-…", "message": "…", "details": … } }` — identik dengan PDO.

**SRS-03 — Satu mesin hitung (NFR-05).** Seluruh perhitungan (CALC-*) berada di satu paket PHP
`App\Domain\Hitung` yang dipakai oleh API layar, laporan, ekspor, impor, dan `barumun-rkap`. Web tidak
menghitung ulang angka anggaran; web hanya menampilkan angka dari API (kecuali pratinjau ketikan sel pada layar
biaya umum, yang dikirim ulang ke API saat disimpan dan memakai hasil API).

**SRS-04 — Tema & tampilan.** Mengikuti PDO: hijau `#0f6b45`, sidebar `#0c3d2c`, latar `#f5f7f3`, font Inter,
radius kartu 18 px. Format angka Indonesia (titik ribuan, koma desimal), Rupiah tanpa desimal (NFR-02). Mockup
v0.1 adalah acuan normatif tata letak; Lampiran A memetakan layar ↔ endpoint. Menu samping mengikuti NFR-11: Overview
(Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Anggaran & Realisasi) → Penyusunan (Draft RKAP, Produksi &
Pendapatan, Impor Excel, Persetujuan) → Pengendalian → Data Dasar (menu asumsi bernama *Kalender Kerja & Asumsi Data Keuangan*, K-41). Sidebar dapat disembunyikan (NFR-12): tombol ☰ di bilah atas atau Ctrl/⌘ + B;
status disimpan di `localStorage` (`rkap.sideOff`) — preferensi tampilan, tidak disimpan di server. Mode **Presentasi** (FR-LAP-07, FR-LAP-08) adalah
lapisan layar penuh di klien (Fullscreen API; Esc keluar) yang memakai respons API yang sama — tanpa endpoint baru.

### 2.2 Autentikasi dan otorisasi

**SRS-05 — Login lewat PDO (K-01, PRD §4).** Pengguna dan peran dimiliki PDO. Alur:
1. Web mengirim email & kata sandi ke `API-01 POST /api/v1/auth/login`.
2. `rkap-api` meneruskan ke endpoint login PDO yang ada (`POST {PDO}/api/v1/auth/login`), lalu memanggil
   `GET {PDO}/api/v1/integration/whoami` dengan token PDO yang diterima (endpoint baru — SRS PDO `PDO-API-01`).
3. Bila peran pengguna termasuk daftar peran RKAP (SRS-06), `rkap-api` menyimpan/memperbarui cermin sesi
   `ENT-02 pengguna_sesi` dan menerbitkan token Sanctum RKAP (masa berlaku 8 jam, perpanjangan bergulir).
   Token PDO tidak disimpan setelah langkah 2.
4. Peran dan cakupan unit dibaca ulang dari PDO setiap login dan setiap 60 menit (JOB-03) lewat
   `GET {PDO}/api/v1/integration/users/{id}/access` memakai akun layanan `INTEGRASI_RKAP` (SRS PDO `PDO-API-08`).
   Selama endpoint itu belum tersedia, sesi yang data aksesnya berumur > 60 menit ditutup dan pengguna login ulang
   (gagal-tertutup) — K-28.

Pengecualian K-20: autentikasi per pengguna tidak dapat lewat MCP (MCP PDO memakai satu akun baca bersama),
sehingga login memakai REST PDO. Semua **pengambilan data** tetap lewat MCP.

**SRS-06 — Matriks peran.**

| Peran (kode PDO) | Baca | Susun unit | Data dasar & asumsi | Impor | Ajukan RKAP | Setujui/tolak | Revisi | Admin |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `MANAJER_KEBUN` | unit dalam cakupan | ✓ (unit cakupan) | fase areal, RKB, norma | ✓ | — | — | usul | — |
| `MANAJER_KEUANGAN` | semua | ✓ (semua unit) | harga, asumsi, HO, biaya umum, investasi | ✓ | ✓ | — | ✓ | — |
| `DIREKTUR_OPERASIONAL` | semua | — | — | — | — | ✓ | — | — |
| `DIREKTUR_KEUANGAN` | semua | — | — | — | — | ✓ | — | — |
| `ADMIN` | semua | — | kegiatan, bahan, satuan, templat, pengaturan | — | — | — | — | ✓ |
| `ASISTEN_KEBUN`, `KERANI` | unit cakupan | — (IS-03) | — | — | — | — | — | — |
| `STAFF_KEUANGAN`, `STAFF_PURCHASING` | **semua unit** — tidak dibatasi cakupan unit PDO (K-28) | — | — | — | — | — | — | — |

**SRS-07 — Cakupan unit (NFR-03).** Cakupan unit = unit yang dikembalikan `whoami` PDO (termasuk unit tertaut
`linked_unit_id` dan, setelah SRS PDO diterapkan, unit dalam kebun yang sama bila PDO mengizinkannya). Diterapkan
sebagai Global Scope `unit_access` pada semua model berkolom `unit_id`, sama dengan pola `EnsureUnitAccess` PDO.

**SRS-08 — Larangan menyetujui sendiri (BR-APR-04).** Pengguna yang mengajukan versi RKAP tidak dapat menyetujui
versi tersebut walau memegang peran penyetuju.

---

## 3. Model data

Semua tabel: kunci `uuid` (ordered UUID), `created_at`, `updated_at`, `created_by`, `updated_by` (id pengguna PDO).
Referensi ke data milik aplikasi lain disimpan sebagai **ID eksternal + snapshot nama** (kolom `*_ref` dan
`*_nama`), tanpa foreign key lintas database dan tanpa menyalin tabel sumber (K-01, README §3 butir 9).

### 3.1 Referensi eksternal (tidak dimiliki RKAP)

| Referensi | Sumber | Disimpan di RKAP sebagai |
| :--- | :--- | :--- |
| Unit kebun | PDO `plantation_units` | `unit_ref` (uuid PDO) + `unit_kode` |
| Kebun | PDO `estates` (baru, SRS PDO) | `kebun_ref` + `kebun_kode` |
| Sub-kategori biaya | PDO `expense_subcategories` | `subkategori_ref` + `subkategori_nama` (snapshot) |
| Blok | Aplikasi Panen `Blok` | `blok_ref` (ID Panen) + `blok_kode` |
| Proyek & item WBD sumber | Aplikasi PMO | `pmo_proyek_ref`, `pmo_item_ref` |

Snapshot nama diperbarui oleh JOB-02 (sinkron referensi); bila referensi hilang di sumber, baris ditandai
`ref_tidak_ditemukan = true` dan muncul sebagai galat validasi FR-VAL-01.

### 3.2 Entitas

| Kode | Tabel | Kolom penting | Rujukan |
| :--- | :--- | :--- | :--- |
| ENT-01 | `tahun_anggaran` | `tahun` (unik), `status` (`dibuka`,`ditutup`), `dibuka_pada` | FR-RKP-01 |
| ENT-02 | `pengguna_sesi` | `pdo_user_id`, `nama`, `email`, `peran`, `unit_refs[]`, `diperbarui_pada` | SRS-05 |
| ENT-03 | `rkap_versi` | `tahun_anggaran_id`, `kode` (`v0`,`R1`,…), `status` (§7), `alasan_revisi`, `diajukan_oleh/pada`, `disahkan_pada`, `induk_versi_id` | BR-APR-*, BR-REV-01 |
| ENT-04 | `rkap_unit` | `rkap_versi_id`, `unit_ref`, `unit_kode`, `kebun_kode`, `jenis` (`kebun`,`proyek`,`ho`,`ternak`), `status_siap` (`belum`,`draf`,`siap`), `hasil_validasi` (jsonb) | FR-RKP-01, FR-VAL-01 |
| ENT-05 | `pusat_biaya` | `rkap_unit_id`, `kode` (lihat SRS-09), `nama`, `fase` (TBM I/II/III bila ada), `basis` (ha/pokok/ekor/kg), `nilai_basis` | FR-RKP-02, BR-HIT-05 |
| ENT-06 | `kelompok_kegiatan` | `pusat_biaya_id`, `no`, `nama`, `urutan`, `kegiatan_id` (master ENT-09; wajib untuk kelompok yang dibuat di layar, unik per pusat biaya — K-42), `templat_kelompok_kode` (untuk biaya umum), `pos_anggaran_kode` (ENT-35; default SRS-09a, dapat diubah ADMIN) | FR-RKP-02, FR-RKP-16 |
| ENT-07 | `baris_rincian` | `kelompok_id`, `jenis` (`hitung`,`nominal_bulanan`), `uraian`, `kegiatan_id`, `bahan_id`, `satuan_kode`, `volume`, `sumber_volume` (`areal`,`produksi`,`manual`), `dosis`, `konversi`, `rotasi`, `tarif`, `tarif_ditimpa` (bool), `alasan_tarif`, `faktor_alokasi`, `total` (dihitung), `metode_fasing` (`rkb`,`rata`,`bulan_tertentu`,`produksi`,`langsung`), `bulan_tertentu[]`, `subkategori_ref`, `subkategori_nama`, `induk_upah_id` (baris bahan → baris upah, BR-HIT-02), `sumber` (`impor`,`layar`), `impor_baris_id` | BR-HIT-01..04/08, FR-RKP-03..06 |
| ENT-08 | `baris_bulan` | `baris_id`, `bulan` (1–12), `nilai` (bigint Rupiah) — 12 baris per `baris_rincian` | BR-FAS-01, BR-HIT-08 |
| ENT-09 | `kegiatan` | `kode`, `nama`, `pusat_biaya_kode`, `satuan_basis`, `subkategori_ref_default`, `pos_anggaran_default`, `aktif` | FR-DAT-04, FR-RKP-16 |
| ENT-10 | `bahan` | `kode`, `nama`, `jenis`, `satuan_kode`, `isi_kemasan`, `subkategori_ref_default`, `sinonim[]` | FR-DAT-05, BR-HRG-03 |
| ENT-11 | `satuan` | `kode`, `nama`, `sinonim[]` (Pkk=Pokok, Pc=Pcs=Bh, Ltr=Liter, …) | FR-DAT-05 |
| ENT-12 | `harga_satuan` | `tahun_anggaran_id`, `kebun_kode`, `bahan_id`, `satuan_kode`, `harga`, `sumber` (`manual`,`impor_termahal`), `catatan` — unik (`tahun`,`kebun`,`bahan`) | BR-HRG-01/02 |
| ENT-13 | `norma_dosis` | `tahun_anggaran_id`, `unit_ref`, `blok_ref` (opsional), `bahan_id`/`kegiatan_id`, `semester`, `dosis`, `satuan`, `sumber` (`PPKS`,`norma`) | BR-HRG-04, FR-DAT-07 |
| ENT-14 | `asumsi_tahunan` | `tahun_anggaran_id`, `kunci` (`harga_tbs`, `target_potongan_sortasi`, …; **bukan** `umk`/`faktor_upah_mandor`/`kenaikan_upah` — K-43), `kebun_kode` (untuk `harga_tbs` dan `target_potongan_sortasi` % — K-37), `nilai`, `satuan` | FR-DAT-09, BR-PND-01 |
| ENT-15 | `areal_statemen` | `tahun_anggaran_id`, `unit_ref`, `blok_ref`, `blok_kode`, `fase` (`TM`,`TBM1`,`TBM2`,`TBM3`,`BIBITAN`,`TANAM_ULANG`), `luas_ha` (snapshot Panen), `pokok` (snapshot Panen), `snapshot_pada` — snapshot hanya untuk ketertelusuran, bukan master; fase diisi/disalin penyusun, tidak dinaikkan otomatis; ancak tidak dikelola (K-31) | FR-DAT-03, K-22 |
| ENT-16 | `luas_non_tanaman` | `tahun_anggaran_id`, `unit_ref`, `jenis` (`kantor`,`perumahan`,`bibitan`,`jalan`,`lain`), `luas_ha` | FR-DAT-03 |
| ENT-17 | `rkb` | `rkap_unit_id`, `kegiatan_id`, `blok_ref`, `bulan`, `volume` | FR-RKP-07 |
| ENT-18 | `produksi_rencana` | `rkap_unit_id`, `bulan`, `sebaran_persen`, `kg`, `tandan`, `hari_panen`; header: `target_kg_ha`, `bjr`, `luas_tm` | FR-RKP-08, BR-PRD-01/02 |
| ENT-19 | `produksi_histori` | `unit_ref`, `tahun`, `bulan`, `kg`, `sumber` (`impor_excel`,`panen`) | FR-RKP-08 |
| ENT-20 | `proyek_tanam_ulang` | `rkap_versi_id`, `rkap_unit_id` (jenis `proyek`), `nama`, `unit_induk_ref`, `unit_pdo_pengendali_ref` (IS-10), `blok_refs[]`, `luas_ha`, `pmo_proyek_sumber_ref`, `belanja_modal` (true) | FR-RKP-10, K-17 |
| ENT-21 | `wbd_kelompok` | `proyek_id`, `kode` (I, II, …), `nama`, `urutan`, `sumber` (`pmo`,`baru`) | FR-RKP-10, K-24 |
| ENT-22 | `wbd_item` | `wbd_kelompok_id`, `kode` (stabil antar versi — FR-RKP-14), `uraian`, `satuan`, `volume`, `tarif`, `biaya`, `rencana_mulai`, `rencana_selesai`, `pmo_item_ref`, `subkategori_ref`, `dihapus` (soft) | FR-RKP-10/14 |
| ENT-23 | `templat_biaya_umum` | `kode_templat` (`BU-2027`), `kelompok_no`, `kelompok_nama`, `pusat_biaya_kode` (`GSK`/`BUM`), `jabatan`, `item`, `urutan`, `subkategori_ref_default`, `pos_anggaran_kode` (kelompok 4–6 → `A5`; lainnya → `A6`) | FR-RKP-11, K-26/27, K-35 |
| ENT-24 | `impor_batch` | `rkap_unit_id`, `jenis_templat`, `berkas_s3_key`, `berkas_hash`, `status` (`diunggah`,`divalidasi`,`disimpan`,`dibatalkan`), `ringkasan` (jsonb), `oleh/pada` | FR-IMP-06/07 |
| ENT-25 | `impor_baris` | `batch_id`, `lembar`, `baris_excel`, `data_mentah` (jsonb), `hasil_pemetaan` (jsonb), `total_excel`, `total_hitung`, `selisih` | FR-IMP-04 |
| ENT-26 | `impor_temuan` | `batch_id`, `impor_baris_id`, `tingkat` (`galat`,`peringatan`), `kode` (ERR-IMP-*), `pesan`, `dikonfirmasi_oleh/pada` | FR-IMP-03/06 |
| ENT-27 | `persetujuan_log` | `rkap_versi_id`, `aksi` (`ajukan`,`setujui`,`tolak`,`sahkan`,`arsipkan`), `peran`, `pengguna_id`, `alasan`, `pada` — append-only | FR-APR-03 |
| ENT-28 | `komentar` | `objek_jenis` (`baris`,`kelompok`,`unit`), `objek_id`, `isi`, `oleh/pada`, `selesai` | FR-RKP-13 |
| ENT-29 | `pagu` | `rkap_versi_id`, `unit_ref`, `subkategori_ref`, `bulan`, `nilai` — dimaterialisasi saat versi *Disahkan* | FR-PDO-01, BR-PGU-* |
| ENT-30 | `realisasi_snapshot` | `unit_ref`, `tahun`, `bulan`, `jenis` (`produksi_kg`,`pendapatan_sp`,`pendapatan_transfer`,`pendapatan_lain`,`pendapatan_ternak`,`beban_bunga`,`biaya_pdo`,`biaya_pmo`,`biaya_mekari`), `subkategori_ref` (opsional), `nilai`, `sumber_tool`, `diambil_pada`, `final` (bool — bulan ditutup) | BR-PND-02, FR-LAP-02/03/07, NFR-10 |
| ENT-31 | `mcp_call_log` | `server`, `tool`, `argumen` (jsonb, tanpa rahasia), `durasi_ms`, `status` (`ok`,`timeout`,`galat`), `pesan_galat`, `pada` | NFR-10 |
| ENT-32 | `mekari_pemetaan` | `unit_ref`, `jenis` (`pendapatan_tbs`,`pendapatan_lain`,`pendapatan_ternak`,`beban_bunga`,`biaya`), `pos_anggaran_kode` (P1/P2/P3/B3; K-36), `akun_id`, `akun_kode`, `akun_nama` (snapshot dari Mekari), `aktif` — satu unit (KP, BN, JM, SS, `KP-Ternak`, HO) dapat dipetakan ke ≥ 1 akun pendapatan; dikelola ADMIN/MANAJER_KEUANGAN, diaudit | K-33, IS-12 |
| ENT-33 | `pengaturan` | `kunci`, `nilai` — mis. `kewajaran_ambang_persen` (FR-VAL-02), `rpl_sumber_realisasi` (IS-12) | FR-VAL-02 |
| ENT-35 | `pos_anggaran` | `kode` (`P1`…`P3`, `A1`…`A6`, `T`, `B1`…`B3`, `C1`…`C4`), `nama`, `golongan` (`pendapatan`,`opex_kebun`,`opex_ternak`,`opex_ho`,`capex`), `ukuran` (`rp`,`rp_ha`,`rp_kg`,`rp_pokok`,`rp_ekor`), `urutan` — data seed baku BR-STR-01, tidak diubah lewat layar | BR-STR-01, K-35 |
| ENT-34 | `audit_log` | `objek_jenis`, `objek_id`, `aksi`, `sebelum` (jsonb), `sesudah` (jsonb), `oleh`, `pada`, `ip` — append-only | NFR-04 |

**SRS-09 — Kode pusat biaya.** `TM` Pemeliharaan TM · `TBM1/TBM2/TBM3` Pemeliharaan TBM per fase · `BIB` Bibitan ·
`PNN` Panen · `ANG` Angkutan TBS · `TRK` Traksi & kendaraan · `GSK` Gaji staf & karyawan kebun · `BUM` Biaya umum ·
`INV` Investasi & tanam ulang · `INN` Investasi non-tanaman · `PDL` Pendapatan lain-lain · `HGS` Head Office — gaji
staf · `HBU` Head Office — biaya umum · `HBB` Head Office — beban bunga & bank · `TRN` Ternak (biaya) · `PTR`
Pendapatan ternak (K-35).
Pembatasan per jenis unit (ERR-RKP-02):
- unit `kebun`: `TM`, `TBM1..3`, `BIB`, `PNN`, `ANG`, `TRK`, `GSK`, `BUM`, `INN`, `PDL`;
- unit `ho`: `HGS`, `HBU`, `HBB`, `INN`;
- unit `proyek`: `INV`;
- unit `ternak`: `TRN`, `PTR`, `GSK`, `BUM`, `INN` (`GSK`/`BUM` = templat RKAP Biaya Umum unit ternak, K-41).

**SRS-09a — Pos anggaran default (BR-STR-01, K-35).** Saat kelompok kegiatan dibuat (layar atau impor),
`pos_anggaran_kode` diisi: `PNN`→`A1`; `ANG`, `TRK`→`A2`; `TM`→ dari `kegiatan.pos_anggaran_default` kelompok
(pemupukan & jangkos `A3`; jalan, jembatan & parit `A5`; lainnya `A4`); `GSK`→`A6`; `BUM`→ dari ENT-23 (`A5` untuk
kelompok templat 4–6, `A6` lainnya); pada unit `ternak`, `GSK` dan `BUM`→`T` (K-41); `TRN`→`T`; `HGS`→`B1`; `HBU`→`B2`; `HBB`→`B3`; `TBM1..3`→`C1`; `BIB`→`C2`;
`INV`→`C3`; `INN`→`C4`; `PDL`→`P2`; `PTR`→`P3`. Kelompok tanpa pos tidak menghalangi simpan, tetapi membuat unit
tidak *siap* (SRS-33) dan tampil di baris *Belum terpetakan* (SRS-37). Kelompok pada pusat biaya `PDL`/`PTR` hanya
boleh ber-pos `P2`/`P3`; pusat biaya lain tidak boleh ber-pos golongan pendapatan (ERR-RKP-04).

**SRS-10 — Uang dan pembulatan (BR-HIT-04).** Kolom antara (`volume`, `dosis`, `konversi`, `rotasi`, `tarif`,
`faktor_alokasi`) bertipe `numeric(20,6)`. `total` disimpan `numeric(20,2)`; `baris_bulan.nilai` dan `pagu.nilai`
bertipe `bigint` Rupiah penuh. Pembulatan ke Rupiah hanya terjadi saat fasing (CALC-05) — sehingga Σ bulan = total
dibulatkan, tanpa selisih.

**SRS-11 — Penguncian.** Seluruh baris milik `rkap_versi` berstatus selain `draf`/`dikembalikan` bersifat baca-saja
(BR-APR-05). Penguncian ditegakkan di Service (bukan hanya di UI) dan menghasilkan `ERR-RKP-01`.

---

## 4. Mesin hitung (`App\Domain\Hitung`)

**CALC-01 — Baris jenis `hitung` (BR-HIT-01).**
```
kebutuhan_per_rotasi = volume × dosis ÷ konversi          (dosis default 1, konversi default 1; konversi = 0 → ERR-HIT-01)
kebutuhan_setahun    = kebutuhan_per_rotasi × rotasi      (rotasi default 1)
total                = kebutuhan_setahun × tarif × faktor_alokasi   (faktor default 1; 0 < faktor ≤ 1, selain itu ERR-HIT-02)
```
- `volume` dengan `sumber_volume = areal` = Σ `luas_ha` atau Σ `pokok` blok berfase sesuai pusat biaya di
  `areal_statemen` unit (dipilih oleh satuan basis kegiatan: `ha` → luas, `pokok` → pokok).
- `volume` dengan `sumber_volume = produksi` = Σ `produksi_rencana.kg` (satuan `kg`) atau Σ `tandan`.
- `tarif` default = `harga_satuan` (kebun unit, tahun, bahan) untuk baris bahan/alat; untuk baris upah = tarif
  pekerjaan unit dari Aplikasi Panen (MCP-07). Bila `tarif_ditimpa = true`, `alasan_tarif` wajib (ERR-HIT-03).
- Baris bahan yang punya `induk_upah_id` memakai `volume` induknya kecuali diubah (BR-HIT-02).

**CALC-02 — Baris jenis `nominal_bulanan` (BR-HIT-08).** `total = Σ baris_bulan.nilai`; tidak ada volume/tarif.
Hanya diizinkan pada pusat biaya `GSK`, `BUM`, `HGS`, `HBU`, `HBB`, `PDL`, `PTR` (K-35). Nilai bulan ≥ 0 (ERR-HIT-04).
Baris pada `PDL`/`PTR` adalah pendapatan: tidak memakai `subkategori_ref` dan tidak menghasilkan pagu (CALC-08).

**CALC-03 — Agregasi Level 1 (BR-HIT-03, FR-RKP-02).** Total kelompok = Σ total baris; total pusat biaya = Σ kelompok;
total unit = Σ pusat biaya. Tidak ada kolom nominal yang dapat diisi langsung pada level 1.

**CALC-04 — Ringkasan (BR-HIT-05/06/07, FR-RKP-01/12).**
- Rp/ha = total pusat biaya ÷ luas fase (TM/TBM); Rp/pokok (BIB) = total ÷ jumlah bibit; Rp/ekor (TRN);
  Rp/kg = total (TM, PNN, ANG) ÷ kg produksi unit.
- Total per pos anggaran = Σ total kelompok dengan `pos_anggaran_kode` itu (CALC-10).
- **HPP lapangan** unit = (TM + PNN + ANG) ÷ kg unit. **COP kebun** unit = Σ pos `A1`…`A6` ÷ kg unit (BR-HIT-06).
  Angka gabungan = Σ biaya unit ÷ Σ kg unit berproduksi (bukan rata-rata angka unit). `null` bila kg = 0.
- Ton/ha unit = kg ÷ 1000 ÷ luas TM areal statemen.
- Pendapatan unit = P1 + P2 (+ P3 untuk unit `ternak`); P1 = Σ bulan (kg bulan × harga TBS kebun) (CALC-07).
  Rp/kg = harga TBS kebun.
- **OPEX** unit = Σ pos golongan `opex_*`; **CAPEX** unit = Σ pos golongan `capex` (K-35).
- **Laba** unit (BR-HIT-07): unit `kebun` = pendapatan − Σ `A1`…`A6`; unit `ternak` = P3 − T; unit `ho`: **tidak
  dihitung dan tidak dikirim** (`null`, BR-HO-01); unit `proyek`: `null` (seluruh biaya CAPEX). CAPEX tidak pernah
  mengurangi laba.
- Konsolidasi: EBITDA = Σ pendapatan − Σ (`A1`…`A6` + `T` + `B1` + `B2`); laba sebelum penyusutan & pajak = EBITDA − `B3`.

**CALC-10 — Agregasi pos anggaran (BR-STR-01, FR-LAP-08).** Untuk satu versi dan himpunan unit: nilai setahun dan 12
bulan per pos = Σ `baris_bulan` dari baris pada kelompok ber-pos itu; P1 dari CALC-07. Ukuran turunan: `rp_ha` =
nilai ÷ Σ luas TM unit (untuk `C1` ÷ Σ luas TBM); `rp_kg` = nilai ÷ Σ kg; `rp_pokok` (`C2`) ÷ jumlah bibit; `rp_ekor`
(`T`) ÷ jumlah ternak (`pusat_biaya.nilai_basis`); persentase = nilai ÷ total pendapatan. Baris hasil: total pendapatan,
total biaya produksi kebun, laba kotor kebun (P1 + P2 − A), laba ternak, EBITDA, laba sebelum penyusutan & pajak,
total CAPEX. Kelompok tanpa pos dijumlahkan ke baris `belum_terpetakan` dan tidak masuk total pos mana pun.

**CALC-05 — Fasing (BR-FAS-01).** Menghasilkan 12 nilai bigint dengan Σ = `round(total)`:
| Metode | Bobot bulan *i* |
| :--- | :--- |
| `rkb` (a) | volume RKB kegiatan baris pada bulan *i* (ENT-17); bila Σ RKB = 0 → ERR-FAS-01 |
| `rata` (b) | 1 untuk semua bulan |
| `bulan_tertentu` (c) | 1 untuk bulan yang dipilih, 0 lainnya; minimal satu bulan (ERR-FAS-02) |
| `produksi` (d) | `produksi_rencana.kg` bulan *i* |
| `langsung` (e) | nilai bulan diisi pengguna; tidak dialokasikan ulang (khusus `nominal_bulanan`) |
| `wbd` (f) | 1 untuk setiap bulan dari bulan `rencana_mulai` s.d. bulan `rencana_selesai` dalam tahun anggaran, 0 lainnya; item tanpa jadwal → bulan pertama proyek (K-29). Dipakai untuk ENT-22 di pohon anggaran dan pagu (CALC-08) |

Alokasi (a–d): `nilai_i = floor(T × w_i ÷ Σw)`, lalu sisa `T − Σ nilai_i` dibagikan 1 Rupiah per bulan ke bulan
dengan pecahan terbesar (metode sisa terbesar; seri → bulan lebih awal). `T = round(total)`.

**CALC-06 — Produksi (BR-PRD-01/02).** `kg_setahun = target_kg_ha × luas_tm`; `kg_bulan = kg_setahun × sebaran_i ÷ 100`
dibulatkan dengan metode sisa terbesar agar Σ = kg_setahun; Σ sebaran harus 100,00 (ERR-PRD-01);
`tandan = kg ÷ bjr`; `hari_panen_i = hari kalender − Minggu − hari libur (MCP-06)`. Sebaran default = proporsi
`produksi_histori` tahun sebelumnya.

**CALC-07 — Pendapatan (BR-PND-01).** `pendapatan_bulan = kg_bulan × harga_tbs(kebun, tahun)`. Bila harga TBS
kebun belum ada di `asumsi_tahunan`, pendapatan = `null` dan unit diberi peringatan `ERR-PND-01` (bukan galat
pemblokir pada draf; pemblokir saat pengajuan — BR-APR-01).

**CALC-08 — Pagu (FR-PDO-01).** Saat versi *Disahkan* (§7) sistem mengisi ENT-29:
`pagu(unit, subkategori, bulan) = Σ baris_bulan.nilai` seluruh baris unit dengan `subkategori_ref` itu
(baris pos golongan `pendapatan` tidak pernah menghasilkan pagu — K-35).
Untuk unit `proyek`, nilai bulanan item WBD memakai fasing `wbd` (CALC-05 f) dan pagu ditulis ke
`unit_pdo_pengendali_ref` proyek (IS-10). Pagu setahun = Σ 12 bulan.

**CALC-09 — Perbandingan versi (BR-REV-02).** Selisih per baris (dicocokkan lewat `baris_rincian.id` asal yang
disalin saat revisi, kolom `asal_baris_id`), kelompok, pusat biaya, sub-kategori PDO: nilai lama, nilai baru, selisih, %.
Untuk versi lintas tahun (tanpa `asal_baris_id` bersama) baris dicocokkan per (pusat biaya, kegiatan/bahan, uraian);
baris tanpa pasangan ditampilkan sebagai *tambah* atau *hapus* (K-29).

**SRS-12 — Uji acuan mesin hitung.** Paket uji wajib memuat kasus dari Excel RKAP 2027 (`data/rkap_excel_2027_baris_anggaran.csv`):
setiap baris impor dihitung ulang dan dibandingkan dengan nilai yang diharapkan di berkas uji. Kasus khusus yang wajib ada:
semprot Gramoxone/Roundup, babat TBM, Rock Phosphate tertulis "Dolomit" di BN/JM, gaji mandor dengan faktor alokasi
162,87 ÷ 200, baris nominal bulanan THR di satu bulan.
Karena CSV ekstrak tidak memuat konversi, faktor alokasi, dan identitas master bahan, uji acuan memeriksa **checkpoint
kebutuhan** (baris dengan kebutuhan, tarif, dan total numerik — 522 baris) ditambah kasus khusus dengan operand eksplisit.
Baris yang totalnya berbeda dengan kebutuhan × tarif × rotasi (14 baris) dicatat sebagai temuan data untuk
dikonfirmasi tim Barumun, bukan kegagalan mesin hitung (K-30).

---

## 5. API REST (`rkap-api`, prefiks `/api/v1`)

Semua endpoint selain `API-01` memerlukan `Authorization: Bearer <token RKAP>`. Parameter tahun default = tahun
anggaran terbuka terbaru; versi default = versi *Draf* terbaru atau, untuk laporan, versi *Berlaku*.

### 5.1 Autentikasi & referensi

| Kode | Metode & path | Fungsi | Peran | Rujukan |
| :--- | :--- | :--- | :--- | :--- |
| API-01 | `POST /auth/login` | Login lewat PDO (SRS-05) → `{token, pengguna, peran, unit}` | semua | SRS-05 |
| API-02 | `POST /auth/logout` | Cabut token RKAP | semua | |
| API-03 | `GET /me` | Profil, peran, unit cakupan | semua | SRS-07 |
| API-04 | `GET /referensi/unit` | Unit & kebun (dari MCP-01/02, cache) | semua | FR-DAT-01 |
| API-05 | `GET /referensi/subkategori` | Kategori › sub-kategori PDO (MCP-03) | semua | FR-RKP-05 |
| API-06 | `GET /integrasi/status` | Status tiap MCP: terakhir sukses, galat terakhir | ADMIN, MANAJER_KEUANGAN | NFR-10 |
| API-07 | `GET /tahun` | Daftar tahun anggaran (tahun, status) untuk pemilih tahun di header | semua | FR-RKP-01, ENT-01 |

### 5.2 Data dasar

| Kode | Metode & path | Fungsi | Rujukan |
| :--- | :--- | :--- | :--- |
| API-10 | `GET /tahun/{tahun}/areal?unit=` | Areal statemen + blok Panen (MCP-05) beserta fase tahun anggaran | FR-DAT-02/03 |
| API-11 | `PUT /tahun/{tahun}/areal/{unit}` | Simpan fase per blok dan luas non-tanaman; `POST …/salin-dari/{tahunLalu}` menyalin fase | FR-DAT-03 |
| API-12 | `GET/POST/PUT/DELETE /kegiatan`, `/bahan`, `/satuan` | Master kegiatan, bahan, satuan & sinonim | FR-DAT-04/05 |
| API-13 | `GET/PUT /tahun/{tahun}/harga?kebun=` | Daftar harga per kebun; riwayat perubahan | FR-DAT-06, BR-HRG-01 |
| API-14 | `GET/PUT /tahun/{tahun}/norma` | Norma & dosis | FR-DAT-07 |
| API-15 | `GET /tahun/{tahun}/kalender?unit=` | Hari libur (MCP-06) + hari efektif per bulan | FR-DAT-08 |
| API-16 | `GET/PUT /tahun/{tahun}/asumsi` | Asumsi tahunan; `harga_tbs` per kebun hanya oleh MANAJER_KEUANGAN. `harga_tbs` dan `target_potongan_sortasi` hanya untuk kebun yang memiliki unit aktif penghasil TBS — bukan `HO`, bukan `*-TERNAK`, bukan `*-RPL`/proyek; selain itu 422 `kebun_kode` (K-41). Kunci `umk`, `faktor_upah_mandor`, `kenaikan_upah` ditolak 422 `kunci` (K-43) | FR-DAT-09, BR-PND-01 |

### 5.3 Penyusunan

| Kode | Metode & path | Fungsi | Rujukan |
| :--- | :--- | :--- | :--- |
| API-20 | `POST /tahun` | Buka tahun anggaran + versi `v0` (kosong / salin tahun lalu) | FR-RKP-01 |
| API-32 | `GET /versi?tahun=` | Daftar versi yang boleh dilihat pengguna (kode, status, tanggal) untuk pemilih versi | FR-APR-03, BR-REV-01 |
| API-21 | `GET /versi/{versi}/unit` | Daftar unit: status, kelengkapan, kg, ton/ha, pendapatan, Rp/kg, `opex`, `capex`, `cop_kebun`, `hpp_lapangan`, `laba` (CALC-04; HO tanpa kolom pendapatan & laba; ternak tanpa produksi, ton/ha, COP) + total | FR-RKP-01, layar RKAP 2027 |
| API-22 | `GET /versi/{versi}/unit/{unit}/pohon?bulan=1` | Pohon Level 1: pusat biaya → kelompok, total & 12 bulan | FR-RKP-02 |
| API-23 | `GET /baris/{id}` | Level 2: baris + rumus terurai + sumber tiap angka | FR-RKP-03 |
| API-24 | `POST /kelompok/{id}/baris`, `PUT /baris/{id}`, `DELETE /baris/{id}` | CRUD baris `hitung` (dihitung ulang server) | FR-RKP-04/05/06 |
| API-25 | `GET/PUT /versi/{versi}/unit/{unit}/biaya-umum` | Grid templat biaya umum: kelompok → (jabatan) → item × 12 bulan; PUT menerima daftar sel `{item_id, bulan, nilai}`; menambah item di dalam kelompok | FR-RKP-11, BR-HIT-08, layar `#/umum` |
| API-26 | `GET/PUT /versi/{versi}/unit/{unit}/produksi` | RKAP produksi: target kg/ha, BJR, sebaran, histori | FR-RKP-08, BR-PRD-01 |
| API-27 | `GET/PUT /versi/{versi}/unit/{unit}/rkb` | RKB per kegiatan × blok × bulan | FR-RKP-07 |
| API-28 | `POST /versi/{versi}/proyek` | Buat proyek tanam ulang; opsi `salin_dari_pmo` → MCP-10 | FR-RKP-10 |
| API-29 | `GET/PUT /proyek/{id}/wbd` | WBD: kelompok & item (tambah, hapus, ubah volume/tarif; kode item baru = maks + 1 di kelompok) | FR-RKP-10, K-24 |
| API-30 | `GET /versi/{versi}/unit/{unit}/validasi` | Jalankan FR-VAL-01/02, kembalikan daftar temuan | FR-VAL-01/02 |
| API-31 | `POST/GET /komentar` | Komentar baris/kelompok/unit | FR-RKP-13 |
| API-33 | `GET /pemetaan?tahun=&unit=` | Layar Pemetaan Sub-kategori PDO pada versi **Berlaku**: `{versi, unit, belum_dianggarkan: [{subkategori_ref, nama, kategori}], baris: [{id, pusat_biaya, kelompok, uraian, subkategori_ref, subkategori_nama, setahun, bulan[12]}]}`. `belum_dianggarkan` = sub-kategori PDO aktif (MCP-03) yang tidak punya baris ENT-29 untuk unit itu | FR-PDO-06, SRS-38 |
| API-34 | `PUT /pemetaan/baris/{id}` `{subkategori_ref, alasan}` | Pindahkan sub-kategori PDO satu baris anggaran pada versi **Berlaku**; pagu dihitung ulang (CALC-11); MANAJER_KEUANGAN; diaudit. Mengembalikan dampaknya: pagu sub-kategori lama & baru sebelum/sesudah per bulan | FR-PDO-06, BR-PGU-05, SRS-38 |
| API-35 | `GET /pemetaan/baris/{id}/dampak?subkategori_ref=` | Pratinjau dampak API-34 tanpa menyimpan: pagu sub-kategori asal turun dari/ke, terpakai di sana menurut MCP-04 | FR-PDO-06, SRS-38 |

### 5.4 Impor

| Kode | Metode & path | Fungsi | Rujukan |
| :--- | :--- | :--- | :--- |
| API-40 | `GET /templat/{jenis}` | Unduh templat baku (`.xlsx`) | FR-IMP-01 |
| API-41 | `POST /versi/{versi}/unit/{unit}/impor` (multipart) | Unggah berkas → `impor_batch` (status `diunggah`), validasi dijalankan di antrean (JOB-01) | FR-IMP-01/02 |
| API-42 | `GET /impor/{batch}` | Pratinjau: ringkasan per pusat biaya, galat, peringatan, selisih hitung ulang, daftar penyeragaman harga | FR-IMP-03..06 |
| API-43 | `POST /impor/{batch}/konfirmasi` | Konfirmasi peringatan (per temuan), ubah pemetaan bahan/sub-kategori | FR-IMP-06, BR-HRG-03 |
| API-44 | `POST /impor/{batch}/simpan` | Tulis ke baris rincian (mengganti isi pusat biaya yang sama dari impor sebelumnya); data non-biaya mengikuti SRS-29a; ditolak bila masih ada galat (ERR-IMP-00) | FR-IMP-06/07/08 |
| API-45 | `GET /versi/{versi}/unit/{unit}/impor` | Riwayat batch impor unit (status, oleh, waktu, ringkasan) | FR-IMP-07 |
| API-46 | `GET /impor/{batch}/unduh` (URL bertanda tangan) | Unduh berkas sumber batch | FR-IMP-07, SRS-35 |
| API-47 | `DELETE /impor/{batch}` | Batalkan batch yang belum disimpan (status `dibatalkan`) | FR-IMP-06 |

### 5.5 Persetujuan & revisi

| Kode | Metode & path | Fungsi | Rujukan |
| :--- | :--- | :--- | :--- |
| API-50 | `POST /versi/{versi}/ajukan` | MANAJER_KEUANGAN; cek BR-APR-01 | FR-APR-01 |
| API-51 | `POST /versi/{versi}/setujui` | DIREKTUR_OPERASIONAL / DIREKTUR_KEUANGAN; BR-APR-02/04 | FR-APR-02 |
| API-52 | `POST /versi/{versi}/tolak` `{alasan}` | BR-APR-03 | FR-APR-02 |
| API-53 | `GET /versi/{versi}/riwayat` | Log persetujuan | FR-APR-03 |
| API-54 | `POST /versi/{versi}/revisi` `{alasan}` | Salin versi berlaku → draf `Rn` | BR-REV-01 |
| API-55 | `GET /versi/{a}/banding/{b}?tingkat=baris|kelompok|pusat|subkategori` | CALC-09 | BR-REV-02, FR-LAP-06 |

### 5.6 Laporan & ekspor

| Kode | Metode & path | Fungsi | Rujukan |
| :--- | :--- | :--- | :--- |
| API-60 | `GET /laporan/dasbor?tahun=` | Kartu Produksi, Pendapatan, OPEX, COP kebun (+ HPP lapangan), Laba (EBITDA), CAPEX (K-35) + rincian unit + status. Versi Berlaku; bila belum ada: versi Draf terakhir dengan `label_versi = "Draf — belum disahkan"` untuk MANAJER_KEBUN, MANAJER_KEUANGAN, DIREKTUR_*; peran lain menerima `versi = null` dan keterangan belum disahkan | FR-LAP-01 |
| API-61 | `GET /laporan/serapan?tahun=&unit=&bulan_sd=` | Anggaran vs pengajuan vs ditransfer vs realisasi PDO per unit × sub-kategori × bulan | FR-LAP-02 |
| API-62 | `GET /laporan/produksi?tahun=&unit=` | Produksi RKAP vs realisasi (kg, janjang, BJR, hari panen) | FR-LAP-03 |
| API-63 | `GET /laporan/arus-kas?tahun=&filter=semua|kebun:<kode>|unit:<kode>|ho&bulan_sd=&rinci_unit=` | Anggaran & realisasi per bulan format arus kas (SRS-30) | FR-LAP-07 |
| API-64 | `GET /laporan/konsolidasi?tahun=&tingkat=pusat|kategori|subkategori` | Rekap konsolidasi | FR-LAP-05 |
| API-65 | `POST /ekspor` `{laporan, parameter, format: xlsx|pdf}` | Ekspor via antrean (JOB-04); hasil di S3, tautan unduh 24 jam | FR-LAP-04 |
| API-66 | `GET /ekspor/{id}` | Status ekspor (pemilik permintaan) dan tautan unduh bila selesai | FR-LAP-04 |
| API-67 | `GET /ekspor/{id}/unduh` (URL bertanda tangan, 24 jam) | Unduh hasil ekspor | FR-LAP-04, SRS-35 |
| API-68 | `POST /laporan/realisasi/buka-ulang` `{tahun, bulan, alasan}` | Buka ulang periode realisasi final (MANAJER_KEUANGAN, diaudit) | BR-PND-02, SRS-30 |
| API-69 | `POST /laporan/realisasi/tutup` `{tahun, bulan}` | Tutup kembali periode yang dibuka ulang (MANAJER_KEUANGAN, diaudit) | BR-PND-02, SRS-30 |
| API-70 | `GET /laporan/anggaran-tahunan?tahun=&filter=semua|kebun:<kode>|unit:<kode>|ho|ternak&tampilan=pos|unit|bulan&rinci=<pos>` | Anggaran tahunan dalam struktur pos anggaran (SRS-37, CALC-10); `rinci` mengembalikan item biaya (pusat biaya › kelompok) asal pos beserta nilai per unit | FR-LAP-08 |
| API-71 | `GET/PUT /kelompok/{id}/pos-anggaran` | Lihat/ubah pos anggaran kelompok (ADMIN; diaudit); master default lewat API-12 (`kegiatan.pos_anggaran_default`) | FR-RKP-16 |
| API-72 | `GET /pusat-biaya/{id}/kegiatan-tersedia`, `POST /pusat-biaya/{id}/kelompok` `{kegiatan_id}`, `DELETE /kelompok/{id}` | Kelompok kegiatan lewat layar (K-42): pilihan = master kegiatan aktif dengan `pusat_biaya_kode` sama yang belum dipakai di pusat biaya itu; `nama` = nama kegiatan, `pos_anggaran_kode` = `kegiatan.pos_anggaran_default` (SRS-09a); tidak menerima nama bebas. Hanya penyusun pada versi Draf/Dikembalikan (ERR-RKP-01), tidak untuk `GSK`/`BUM`/`INV`/pusat biaya nominal bulanan (ERR-RKP-02); kegiatan ganda → 422; hapus kelompok berisi baris → ERR-RKP-05. Diaudit (ENT-34) | FR-RKP-04, FR-RKP-16 |

---

## 6. Integrasi MCP

### 6.1 Klien MCP di `rkap-api`

**SRS-20 — McpClient.** Satu kelas `App\Integrasi\McpClient` memanggil MCP server lain dengan JSON-RPC 2.0 lewat
Streamable HTTP (`POST {MCP_URL}` dengan `{"jsonrpc":"2.0","method":"tools/call","params":{"name":…,"arguments":…}}`).
- Konfigurasi per server di `.env`: `MCP_<SERVER>_URL`, `MCP_<SERVER>_TOKEN` (Bearer), batas waktu
  (default 8 detik; 3 detik untuk tool yang dipanggil saat memuat layar).
- **Daftar putih tool**: hanya tool di tabel SRS-21 yang boleh dipanggil; tool SQL bebas (mis. `barumun-panen.query`)
  ditolak oleh McpClient (K-20).
- Setiap panggilan dicatat di ENT-31 (tanpa token/kata sandi).
- Hasil disimpan di cache Redis sesuai TTL; data realisasi juga ditulis ke ENT-30. Bila panggilan gagal, layanan
  memakai nilai terakhir dari ENT-30/cache dan mengembalikan `meta.sumber_basi = {server, terakhir_sukses_pada}`
  agar UI menampilkan "data per <waktu>" (NFR-10).
- Akun di balik setiap MCP adalah akun baca bersama lintas unit; pembatasan per unit tetap diterapkan RKAP (SRS-07).

**SRS-21 — Pemakaian tool (MCP-xx).** Server MCP `barumun-pdo`, `barumun-panen`, `barumun-pmo`, dan `mekari-jurnal`
**sudah berjalan** di server AWS yang sama (K-21); tidak ada server MCP baru. Status: *ada* = tool sudah tersedia di
server itu hari ini; *baru* = **tool tambahan** yang harus ditambahkan pemilik aplikasi ke server MCP-nya yang sudah ada.

| Kode | Data | Server.tool | Status | Argumen pokok | TTL | Dipakai oleh |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| MCP-01 | Unit kebun | `barumun-pdo.list_units` | ada | — | 1 jam | API-04, JOB-02 |
| MCP-02 | Kebun & anggotanya | `barumun-pdo.list_estates` | baru (SRS PDO `PDO-MCP-01`) | — | 1 jam | API-04 |
| MCP-03 | Kategori › sub-kategori | `barumun-pdo.list_subcategories` | baru (`PDO-MCP-02`) | `include_inactive` | 1 jam | API-05, impor |
| MCP-04 | Pengajuan, ditransfer & realisasi per unit × sub-kategori × bulan | `barumun-pdo.budget_usage` | baru (`PDO-MCP-03`) | `year`, `units[]`, `month_from`, `month_to` | 10 menit | API-61, API-63 |
| MCP-05 | Blok | `barumun-panen.list_blok` | baru (Lampiran B-1) | `unit`, `tahun` | 1 jam | API-10 |
| MCP-06 | Hari libur | `barumun-panen.list_hari_libur` | baru (B-2) | `tahun` | 1 hari | API-15, CALC-06 |
| MCP-07 | Tarif upah pekerjaan | `barumun-panen.list_tarif_pekerjaan` | baru (B-3) | `unit`, `tahun` | 1 jam | CALC-01 |
| MCP-08 | Realisasi produksi & pendapatan versi SP (per unit, bulanan), termasuk berat kirim & potongan sortasi dari SP PKS (K-37) | `barumun-panen.get_realisasi_bulanan` (baru — PNN-T-04); cadangan: `get_production_summary` per bulan, `get_production_trend`, `get_production_vs_target` (PNN-K-01..03) | baru / ada | unit, tahun | 10 menit | API-62, API-63 |
| MCP-09 | Realisasi harga TBS | `barumun-panen.get_harga_tbs_trend` | ada | unit, periode | 1 jam | API-62 |
| MCP-10 | Struktur WBD proyek | `barumun-pmo.get_wbd` | baru (B-5) | `project`, `baseline` | — (sekali saat salin) | API-28 |
| MCP-11 | Realisasi biaya tanam ulang per bulan & progres | `barumun-pmo.get_realisasi_biaya_bulanan` (baru — PMO-T-02); `budget_vs_realization`, `project_dashboard` (PMO-K-02/03) | baru / ada | `project`, `tahun` | 10 menit | API-63 (IS-12) |
| MCP-12 | Realisasi pemeliharaan vs rencana | `barumun-panen.get_pemeliharaan_vs_rencana` | ada | unit, periode | 1 jam | FR-RKP-07 (kolom realisasi RKB) |
| MCP-13 | **Semua realisasi pendapatan** (TBS versi transfer, pendapatan lain-lain, pendapatan ternak) dan beban bunga & bank **per unit** — PDO tidak mencatat pendapatan (K-36) | `mekari-jurnal.general_ledger_get_api_v1_general_ledger` (mutasi per akun) — cadangan `profit_loss_list` per bulan — untuk akun yang dipetakan di ENT-32 (per unit & pos); daftar akun untuk layar pemetaan: `accounts_list` | ada (K-33) | periode bulan, akun | 10 menit | API-63 |
| MCP-14 | Biaya di luar PDO | `mekari-jurnal.profit_loss_list` / `journal_entries_list` + ENT-32 | ada; pemetaan **IS-12** | periode, akun/tag | 1 jam | API-63 |

Argumen tool *ada* mengikuti skema masing-masing server saat ini; uji integrasi (SRS-50) memastikan nama
argumen sebelum rilis. **MCP-13 (K-33):** realisasi pendapatan versi transfer unit *u* bulan *m* = Σ mutasi kredit −
debit akun pendapatan yang dipetakan ke *u* pada bulan *m* (BN dan JM memiliki akun terpisah). Nilai kebun = Σ unit
anggotanya; Semua = Σ seluruh unit. Unit yang belum dipetakan menampilkan "belum dipetakan".

### 6.2 MCP server `barumun-rkap` (disediakan RKAP)

**SRS-22 — Bentuk server.** `apps/mcp` di repo RKAP, TypeScript, pola identik `barumun-pdo` MCP: hanya baca,
memanggil `rkap-api` dengan akun layanan, mode `http` (Streamable HTTP) di belakang reverse proxy, Bearer token
per klien (`MCP_AUTH_TOKEN_PDO`, `MCP_AUTH_TOKEN_PANEN`, `MCP_AUTH_TOKEN_PMO`), `/healthz`. Endpoint internal
yang dipanggilnya: `GET /api/v1/internal/pagu`, `/internal/target-produksi`, `/internal/wbd`, `/internal/versi`
(RKT-04; hanya dapat diakses token layanan, tidak dari browser). Setiap token klien hanya melihat tool yang menjadi
haknya: PDO → `get_pagu`, Panen → `get_target_produksi`, PMO → `get_wbd_proyek`; `list_versions` untuk semua.

| Kode | Tool | Argumen | Keluaran | Pemanggil | Rujukan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| RKT-01 | `get_pagu` | `unit` (kode/uuid PDO, wajib), `year` (wajib), `month` (1–12, opsional), `subcategories[]` (uuid PDO, opsional) | `{ versi: {id, kode, disahkan_pada}, unit, tahun, baris: [{subcategory_id, subcategory_name, bulan: [12 × Rp], pagu_sd_bulan, pagu_setahun}] }`; bila tidak ada versi *Berlaku* → `{versi: null}` | PDO (form PDO, PDO Tambahan) | FR-PDO-01, BR-PGU-01/04 |
| RKT-02 | `get_target_produksi` | `unit`, `year` | `{ versi, unit, tahun, bulan: [{bulan, kg, tandan, hari_panen}], kg_setahun, target_kg_ha, bjr }` | Aplikasi Panen (pengganti TargetProduksi manual) | K-22, PRD §10 |
| RKT-03 | `get_wbd_proyek` | `project` (id/nama proyek RKAP), `version` (opsional; default *Berlaku*) | `{ proyek, versi, kelompok: [{kode, nama, item: [{kode, uraian, satuan, volume, tarif, biaya, rencana_mulai, rencana_selesai, pmo_item_ref}]}], total }` | Aplikasi PMO | FR-RKP-14, K-24 |
| RKT-04 | `list_versions` | `year` | daftar versi + status + tanggal sah | semua | BR-REV-01 |

**SRS-23 — Kinerja `get_pagu` (NFR-06).** Dibaca dari ENT-29 (bukan dihitung ulang) dengan cache Redis per
(versi, unit) — invalidasi saat versi baru *Disahkan*. Target p95 < 300 ms di `rkap-api`, < 500 ms ujung ke ujung.

**SRS-24 — Hanya versi Berlaku.** RKT-01/02/03 tanpa argumen versi selalu memakai versi berstatus `disahkan`
(Berlaku) tahun itu. Draf dan revisi yang sedang diproses tidak pernah terlihat oleh aplikasi lain (BR-REV-01).

---

## 7. Siklus versi dan persetujuan

**SRS-25 — Mesin status `rkap_versi`.**

| Dari | Aksi (API) | Ke | Syarat | Efek |
| :--- | :--- | :--- | :--- | :--- |
| — | API-20 / API-54 | `draf` | — | versi baru, salinan baris (revisi) |
| `draf` | ajukan (API-50) | `diajukan` | semua `rkap_unit.status_siap = siap` (FR-VAL-01), harga TBS tiap kebun berproduksi ada, Σ fasing = total tiap baris; peran MANAJER_KEUANGAN | kunci (SRS-11), notifikasi WA ke dua direktur |
| `diajukan` | setujui oleh satu direktur | `disetujui_sebagian` | BR-APR-04 | log |
| `disetujui_sebagian` | setujui oleh direktur lainnya | `disahkan` | peran berbeda dari persetujuan pertama | CALC-08 (pagu), versi `disahkan` sebelumnya → `diarsipkan`, invalidasi cache RKT, notifikasi |
| `diajukan` / `disetujui_sebagian` | tolak (API-52) | `dikembalikan` | alasan wajib | persetujuan yang ada gugur (BR-APR-03), buka kunci, notifikasi |
| `dikembalikan` | ubah lalu ajukan | `diajukan` | sama dengan baris kedua | |

Status ditampilkan di UI: Draf, Diajukan, Disetujui Sebagian, Disahkan (= Berlaku), Dikembalikan, Diarsipkan.
Hanya satu versi `disahkan` per tahun (indeks unik parsial). Transisi dijalankan dalam satu transaksi database
dengan kunci baris pada `rkap_versi`.

**SRS-26 — Notifikasi (FR-APR-02).** WhatsApp lewat gateway yang sama dengan PDO (pengaturan gateway dibaca dari
konfigurasi RKAP sendiri, bukan dari database PDO). Templat: diajukan, disetujui sebagian, disahkan, dikembalikan.
Kegagalan kirim tidak membatalkan transisi; dicatat dan dicoba ulang (JOB-05).

---

## 8. Impor Excel (FR-IMP)

**SRS-27 — Jenis templat.** `areal`, `produksi`, `tm`, `tbm`, `bibitan`, `panen`, `angkutan`, `traksi`, `ternak`,
`biaya_umum`, `investasi`, `ho`, `rkb`, serta `excel_kebun_2027` (format lama, FR-IMP-02).

**SRS-28 — Pembacaan templat Biaya Umum (K-26/27).** Berkas acuan `data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx`:
- Judul baris 2–3; kepala tabel baris 5–6: `C`=NO, `D`=URAIAN (kelompok), `E`=jabatan (kelompok 1), `F`=item,
  `G..R`=JAN..DES, `S`=JLH. Data mulai baris 8; baris kosong adalah pemisah.
- Baris dengan nilai di `C` membuka kelompok baru (`C`=nomor, `D`=nama kelompok; `D` baris berikutnya tanpa `C`
  adalah lanjutan nama, mis. "(JALAN UTAMA, DILUAR JALAN PRODUKSI)").
- Nilai di `E` membuka sub-kelompok jabatan (kelompok 1–2). Nilai di `F` adalah item dan bulan-bulannya.
- Item dicocokkan ke ENT-23 berdasarkan (kelompok_no, jabatan, nama item ternormalisasi: huruf besar, spasi
  tunggal, perbaikan ejaan terdaftar — mis. KETENAGAKERAJAAN → KETENAGAKERJAAN, VOODING, PEMBELIN → PEMBELIAN).
  Item yang tidak cocok menjadi item baru di kelompok tersebut dengan peringatan `ERR-IMP-21`.
- `S` (JLH) dibandingkan dengan Σ G..R; beda > Rp 1 → peringatan `ERR-IMP-22`. Sel non-angka → galat `ERR-IMP-23`.
- Setiap item menjadi satu `baris_rincian` jenis `nominal_bulanan` di pusat biaya `GSK` (kelompok 1–2) atau `BUM` (3–15).

**SRS-29 — Pembacaan Excel kebun 2027 (FR-IMP-02).** Pemetaan kolom mengikuti hasil analisis
(`handover/Analisis_Excel_RKAP_Kebun_2027_2026-11-26.md`) dan ekstrak `data/rkap_excel_2027_baris_anggaran.csv`:
kelompok_no, kelompok, uraian, satuan, volume, dosis, kebutuhan, satuan_kebutuhan, tarif, rotasi, total. Lembar yang
dibaca per berkas didaftarkan di konfigurasi impor. Langkah: (1) baca, (2) normalisasi satuan via sinonim, (3) cocokkan
bahan (BR-HRG-03), (4) penyeragaman harga termahal per kebun (BR-HRG-02) — perubahan dicatat sebagai peringatan
`ERR-IMP-12`, (5) hitung ulang CALC-01 dan catat selisih (FR-IMP-04), (6) isi sub-kategori PDO default dari kegiatan/bahan.

**Kode temuan impor.**

| Kode | Tingkat | Arti |
| :--- | :--- | :--- |
| ERR-IMP-00 | galat | Masih ada galat — simpan ditolak |
| ERR-IMP-01 | galat | Struktur berkas/lembar tidak dikenali |
| ERR-IMP-02 | galat | Kolom wajib kosong |
| ERR-IMP-03 | galat | Satuan tidak dikenal |
| ERR-IMP-10 | peringatan | Bahan tidak cocok ke master — pilih bahan |
| ERR-IMP-11 | peringatan | Harga menyimpang > ambang dari bahan sama di kebun lain (kasus "Dolomit" Rp 147.500) |
| ERR-IMP-12 | peringatan | Harga diseragamkan ke harga termahal kebun |
| ERR-IMP-13 | peringatan | Selisih hitung ulang vs Excel ≠ 0 |
| ERR-IMP-14 | galat | Sub-kategori PDO tidak dapat ditentukan |
| ERR-IMP-21..23 | peringatan/galat | Templat biaya umum (SRS-28) |

**SRS-29a — Data non-biaya dan aturan impor (FR-IMP-05/06/08, K-30).**
- *Areal*: kolom luas/pokok dalam berkas tidak disimpan (milik Panen); hanya dipakai sebagai pembanding di pratinjau.
- *Histori produksi*: disimpan ke ENT-19 (`sumber = impor_excel`).
- *Rencana produksi* (ENT-18) dan *RKB* (ENT-17): menimpa isi versi Draf/Dikembalikan untuk unit (produksi) atau
  kegiatan × blok (RKB) yang sama, setelah konfirmasi penyusun di API-43; dalam satu transaksi dengan simpan biaya.
- *Anomali harga* (ERR-IMP-11): ambang = `pengaturan.kewajaran_ambang_persen` (default 20%).
- *Fasing*: baris dari berkas lama tanpa fasing diberi metode `rata`.
- *Penyeragaman harga termahal* (ERR-IMP-12): hanya untuk bahan & satuan yang cocok, dan hanya mengubah baris versi
  Draf/Dikembalikan.
- *Sub-kategori PDO* yang tidak dapat dipastikan dari master: ERR-IMP-14 sampai dipilih penyusun.
- Angka Excel disimpan di `impor_baris.total_excel` sebagai pembanding; nilai yang disimpan selalu hasil hitung ulang.

Impor satu unit (± 700 baris) selesai < 30 detik (NFR-07); dijalankan di antrean (JOB-01) dengan status yang dapat
dipantau web.

---

## 9. Laporan

**SRS-30 — Laporan arus kas bulanan (FR-LAP-07, API-63).**
- Kolom: 12 bulan × {Anggaran, Realisasi, Selisih = Realisasi − Anggaran}, lalu Total s.d. bulan terakhir
  (anggaran s.d., realisasi s.d., selisih) dan Anggaran setahun.
- Baris: PENDAPATAN (produksi ton; pendapatan SP; pendapatan Mekari; selisih Mekari − SP; total pendapatan versi
  Mekari) — BIAYA dipisah **OPEX** (per pusat biaya golongan opex; subtotal) dan **CAPEX** (`TBM1..3`, `BIB`, `INV`,
  `INN`; subtotal), opsi rinci per unit, total biaya = OPEX + CAPEX (K-35) — POSISI CASH (bulan berjalan = pendapatan −
  total biaya; kumulatif s.d. bulan). Kumulatif kolom total = nilai bulan terakhir.
- Filter `unit:<kode>` (K-34): seluruh bagian — PENDAPATAN (produksi, SP, Mekari per akun unit), BIAYA, POSISI CASH — dan
  kartu dihitung hanya untuk unit itu; BN dan JM tidak pernah digabung — keduanya kebun berbeda (K-38), sehingga
  hanya bertemu pada filter `semua` (konsolidasi). Filter `kebun:<kode>` menggabungkan unit di dalam satu kebun saja,
  yang relevan untuk `kebun:KP` (KP + KP-Ternak) dan `kebun:SS` (SS + SS-RPL).
- Filter `ho`: hanya bagian BIAYA dan kartu biaya/selisih biaya/sisa anggaran setahun (BR-HO-01); API tidak
  mengirim bagian pendapatan dan posisi cash. Bila anggaran HO = 0, API mengirim `anggaran_kosong: true`.
- Kartu: pendapatan (versi transfer), biaya, surplus/minus — masing-masing realisasi s.d., anggaran s.d., capaian %,
  status (`sesuai_atau_di_atas` / `di_bawah` untuk pendapatan & surplus; `dalam` / `melebihi` untuk biaya).
  Capaian % = `null` bila anggaran ≤ 0.
- Sumber realisasi: produksi & pendapatan SP = MCP-08; pendapatan Mekari = MCP-13; biaya = MCP-04 (realisasi PDO)
  ditambah MCP-11 untuk proyek tanam ulang dan MCP-14 untuk biaya di luar PDO. Pendapatan lain-lain, pendapatan ternak, dan
  beban bunga & bank = MCP-13 (akun Mekari per unit & pos, K-36); tidak ada pendapatan dari PDO. Aturan anti hitung ganda tanam ulang
  dikendalikan `pengaturan.rpl_sumber_realisasi` (`pmo` = pakai PMO dan kecualikan unit RPL dari realisasi PDO;
  `pdo` = sebaliknya). **Ditetapkan `pmo` (K-29, IS-12 ditutup).**
- Bulan yang belum memiliki realisasi: sel realisasi & selisih kosong (`null`), bukan 0.
- Mode **Presentasi** (FR-LAP-07): tabel yang sama ditampilkan layar penuh (SRS-04); ganti filter/rinci per unit memanggil
  ulang API-63 dengan parameter yang sama seperti layar biasa.
- Snapshot bulan ditutup (BR-PND-02): JOB-06 menandai ENT-30 `final = true` untuk bulan sebelumnya pada tanggal 10
  bulan berjalan; nilai final tidak berubah walau sumber berubah, kecuali dibuka ulang oleh MANAJER_KEUANGAN (API-68,
  diaudit). Periode yang dibuka ulang ditutup kembali oleh MANAJER_KEUANGAN (API-69, diaudit) dan **tidak** ditutup
  otomatis oleh JOB-06 (ENT tabel `realisasi_periode`: `tahun`, `bulan`, `final`, `dibuka_manual`, `oleh/pada`) — K-32.
- Biaya PDO pada sub-kategori yang dipakai lebih dari satu pusat biaya dalam unit yang sama tetap masuk total biaya dan
  ditampilkan di baris **"Belum terpetakan ke pusat biaya"** (K-32).

**SRS-37 — Anggaran Tahunan (FR-LAP-08, API-70, K-35).**
- Versi yang dipakai sama dengan API-60 (Berlaku; bila belum ada, Draf terakhir dengan `label_versi`).
- `tampilan=pos`: baris ENT-35 berurutan Pendapatan (P1–P3, total) → OPEX kebun (A1–A6, total, laba kotor kebun) →
  OPEX ternak (T, laba ternak) → OPEX HO (B1–B3) → EBITDA, laba sebelum penyusutan & pajak → CAPEX (C1–C4, total) →
  baris `belum_terpetakan` bila ada; kolom `nilai`, `rp_ha`, `rp_kg`, `persen_pendapatan` (CALC-10). Pos tanpa nilai
  dikirim dengan `nilai: 0` dan `terisi: false` (layar menulis "belum diisi").
- `tampilan=unit`: kolom per unit (urutan `kebun` → `ternak` → `ho` → `proyek`) + total; hanya untuk `filter=semua`
  atau `kebun:<kode>`. Setiap sel unit memuat `nilai`, `rp_ha` (÷ luas TM unit), `rp_kg` (÷ kg TBS unit) dengan aturan
  CALC-10 yang sama; kolom total juga `persen_pendapatan`. Unit tanpa nilai tetap dikirim dengan `terisi: false`
  (layar menampilkan kolom kosong). Dipakai juga oleh mode **Presentasi** layar penuh (FR-LAP-08).
- `rinci=<pos>` mengembalikan **item biaya** (`pusat_biaya` › `kelompok`, dikelompokkan lintas unit) dengan `nilai`
  subtotal dan `unit[]` {`unit`, `nilai`} di bawahnya; pada `tampilan=unit` nilai item dipecah per kolom unit.
- `tampilan=bulan`: 12 kolom bulan + total.
- Filter `ho`: hanya B1–B3 dan C4 HO (BR-HO-01). Filter `ternak`: hanya P3, T, laba ternak, C4 ternak (BR-TRK-01).
  Filter `unit:<kode>` (unit `kebun`): P1, P2, A1–A6, C1, C2, C4 — tanpa B, T, dan C3. Filter `kebun:<kode>`: seperti
  unit kebun ditambah C3 dari unit `proyek` yang lokasinya di kebun itu (K-17). Unit `proyek`: hanya C3. EBITDA hanya dikirim pada `filter=semua`.
- Blok `asumsi`: harga TBS per kebun (ENT-14), luas TM, produksi kg, serta upah HK, harga pupuk utama, dan BBM dari
  ENT-12/ENT-14 bila ada. Blok `kpi` (BR-STR-02): `cop_kebun`, `hpp_lapangan`, `harga_jual`, `biaya_produksi_per_ha`,
  `ebitda_per_ha` (filter semua) atau `laba_kotor_per_ha`, `capex`, `capex_per_ha`, serta (K-37)
  `potongan_sortasi_persen` {anggaran = ENT-14 `target_potongan_sortasi` kebun, realisasi s.d. bulan = Σ `potongan_kg` ÷
  Σ `kg_kirim` dari MCP-08} dan `harga_bersih` {anggaran = (P1 − A2) ÷ kg × (1 − target ÷ 100); realisasi = (Σ
  `pendapatan_sp` − realisasi A2) ÷ Σ `kg_kirim`}. Nilai gabungan ditimbang dengan kg; `null` bila target belum
  ditetapkan atau belum ada realisasi.
- Ekspor lewat API-65 (`laporan = anggaran-tahunan`). **Excel**: satu berkas, lembar berurutan `Konsolidasi` → satu
  lembar per kebun dengan > 1 unit (`Kebun <nama>`) → satu lembar per unit (`<kode> <nama>`, ≤ 31 karakter), dengan
  aturan pos per filter di atas. Kolom: Pos, Uraian, Rp setahun, Rp/ha TM, Rp/kg TBS, % pendapatan; setiap pos diikuti
  baris rincian `unit › pusat biaya › kelompok`. Judul lembar memuat tahun, kode & status versi. **PDF**: tampilan layar.

**SRS-38 — Pemetaan Sub-kategori PDO (FR-PDO-06, API-33..35, K-39).**

Satu-satunya perubahan yang boleh menyentuh versi **Berlaku** selain pengesahan; `KonteksRkap::periksaKunci()`
dilewati **hanya** untuk kolom `subkategori_ref`/`subkategori_nama` pada ENT-07 dan hanya lewat API-34. Setiap
kolom lain tetap menghasilkan `ERR-RKP-01`.

- **Peran:** MANAJER_KEUANGAN saja (AksesRkap aksi `pemetaan`). Peran lain: `ERR-AUTH-02`.
- **Versi:** hanya versi berstatus `disahkan` pada tahun itu. Bila tidak ada: `ERR-PMT-01`.
- **Alasan wajib**, minimal 10 karakter: `ERR-PMT-03`.
- **CALC-11 — hitung ulang pagu.** Dalam satu transaksi: ubah `subkategori_ref` baris, lalu hitung ulang baris
  ENT-29 untuk (`unit_ref` baris itu) × (sub-kategori lama, sub-kategori baru) × 12 bulan dari `baris_bulan`
  seluruh baris unit tersebut. Baris ENT-29 yang menjadi `0` dihapus; yang belum ada dibuat. Cache `get_pagu`
  (SRS-23) untuk (versi, unit) dibatalkan.
- **Invarian (BR-PGU-05).** Σ `pagu.nilai` untuk unit itu per bulan sebelum = sesudah. Bila berbeda, transaksi
  dibatalkan dan `ERR-PMT-02` dikembalikan — pemetaan ulang tidak pernah menambah atau mengurangi anggaran.
- **Jejak.** `audit_log` (ENT-34) `objek_jenis = 'baris_rincian'`, `aksi = 'pemetaan_subkategori'`, `sebelum`/
  `sesudah` berisi `subkategori_ref`, `subkategori_nama`, dan `alasan`. Perbandingan versi (CALC-09, tingkat
  `subkategori`) membaca perubahan ini.
- **PDO yang terlanjur diajukan tidak terpengaruh** — PDO menyimpan pagu yang dipakai saat pengajuan (BR-PGU-04).
- **Batas.** Layar tidak dapat membuat baris anggaran baru atau mengubah nilai. Sub-kategori yang memang tidak
  dianggarkan diarahkan ke revisi RKAP (API-54, BR-REV-01).

**SRS-31 — Serapan (FR-LAP-02, API-61).** Per unit × sub-kategori × bulan: anggaran (ENT-29 atau baris versi berlaku),
pengajuan (status diajukan s.d. final, bulanan + Tambahan), **ditransfer** (`ditransfer` MCP-04: transfer HO ke kebun
berstatus committed untuk PDO tersebut, per bulan periode PDO; ≤ pengajuan final, selisihnya = belum ditransfer), realisasi,
serapan % = realisasi ÷ anggaran s.d. bulan.
Semua angka PDO dari MCP-04.

**SRS-32 — Ekspor (FR-LAP-04).** Excel dan PDF dengan susunan lembar kebun (Areal Statemen, Produksi, Pemel. TM, Panen,
Angkutan, HPP, RKB, Biaya Umum — format templat SRS-28). Dibuat dari data yang sama dengan API (SRS-03).

---

## 10. Validasi unit (FR-VAL)

**SRS-33 — Aturan siap (FR-VAL-01).** Unit `kebun` *siap* bila: (1) areal statemen tahun anggaran ada; (2) unit dengan
luas TM > 0 memiliki produksi rencana dengan Σ sebaran 100%; (3) semua baris memiliki `subkategori_ref` yang masih
aktif di PDO; (4) Σ `baris_bulan` = round(total) setiap baris; (5) tidak ada galat impor terbuka; (6) tidak ada
`ref_tidak_ditemukan`; (7) semua kelompok kegiatan punya `pos_anggaran_kode` (SRS-09a, K-35). Syarat (3) tidak berlaku
untuk baris pos golongan `pendapatan`. Unit `ho`: (3)–(7). Unit `ternak`: (3)–(7). Unit `proyek`: (3)–(7) + unit PDO
pengendali terisi (IS-10).

**SRS-34 — Kewajaran (FR-VAL-02).** Peringatan (tidak memblokir) bila Rp/ha atau Rp/kg menyimpang lebih dari
`pengaturan.kewajaran_ambang_persen` (default 20%) dari tahun lalu atau rata-rata unit sejenis; harga ditimpa; dosis
berbeda dari norma.

---

## 11. Tugas latar

| Kode | Tugas | Jadwal |
| :--- | :--- | :--- |
| JOB-01 | Proses impor (validasi, hitung ulang, pratinjau) | antrean, saat unggah |
| JOB-02 | Sinkron referensi PDO (unit, kebun, sub-kategori) & tandai referensi hilang | tiap jam |
| JOB-03 | Segarkan peran & cakupan pengguna aktif dari PDO | tiap 60 menit |
| JOB-04 | Ekspor laporan | antrean |
| JOB-05 | Kirim ulang notifikasi WA gagal | tiap 5 menit, maks. 5 kali |
| JOB-06 | Tarik realisasi bulan berjalan & tutup snapshot bulan lalu (ENT-30) | tiap jam; tutup tanggal 10 |

---

## 12. Kode galat (selain ERR-IMP)

| Kode | HTTP | Arti |
| :--- | :--- | :--- |
| ERR-AUTH-01 | 401 | Email/kata sandi PDO salah |
| ERR-AUTH-02 | 403 | Peran PDO tidak memiliki akses RKAP |
| ERR-AUTH-03 | 403 | Unit di luar cakupan pengguna |
| ERR-RKP-01 | 409 | Versi terkunci (bukan draf/dikembalikan) |
| ERR-RKP-02 | 422 | Jenis pusat biaya tidak sesuai jenis unit (SRS-09) |
| ERR-RKP-03 | 422 | Baris `nominal_bulanan` di pusat biaya yang tidak mengizinkannya |
| ERR-RKP-04 | 422 | Pos anggaran tidak sesuai pusat biaya: pos pendapatan hanya untuk `PDL`/`PTR` (SRS-09a) |
| ERR-RKP-05 | 409 | Kelompok kegiatan masih berisi baris rincian; hapus barisnya lebih dulu (API-72, K-42) |
| ERR-HIT-01 | 422 | Konversi = 0 |
| ERR-HIT-02 | 422 | Faktor alokasi di luar (0, 1] |
| ERR-HIT-03 | 422 | Tarif ditimpa tanpa alasan |
| ERR-HIT-04 | 422 | Nilai bulan negatif |
| ERR-FAS-01 | 422 | Fasing RKB tanpa volume RKB |
| ERR-FAS-02 | 422 | Fasing bulan tertentu tanpa bulan |
| ERR-PRD-01 | 422 | Σ sebaran produksi ≠ 100% |
| ERR-PND-01 | 200 (peringatan) / 422 saat ajukan | Harga TBS kebun belum ditetapkan |
| ERR-APR-01 | 422 | Ada unit belum siap saat pengajuan |
| ERR-APR-02 | 403 | Menyetujui versi yang diajukan sendiri |
| ERR-APR-03 | 409 | Peran ini sudah menyetujui versi tersebut |
| ERR-APR-04 | 422 | Penolakan tanpa alasan |
| ERR-PMT-01 | 409 | Belum ada versi RKAP *Berlaku* untuk tahun itu, sehingga tidak ada pagu untuk dipetakan |
| ERR-PMT-02 | 409 | Pemetaan ulang mengubah total anggaran unit — perubahan dibatalkan (BR-PGU-05) |
| ERR-PMT-03 | 422 | Alasan pemetaan ulang wajib diisi, minimal 10 karakter |
| ERR-MCP-01 | 503 | MCP sumber tidak tersedia dan tidak ada data terakhir |
| ERR-MCP-02 | 502 | Jawaban MCP tidak sesuai skema |
| ERR-HTTP-`<status>` | 400/401/403/404/405/413/419/422/429/500/503 | Galat umum kerangka kerja tanpa kode domain (rute tidak ada, format permintaan, batas laju, galat internal). Pesan tanpa detail internal (K-28) |

---

## 13. Kebutuhan non-fungsional — penerapan

| NFR | Penerapan |
| :--- | :--- |
| NFR-01 | SRS-01, repo `barumun-rkap` (monorepo api/web/mcp) |
| NFR-02 | Utilitas format tunggal di web (`formatRupiah`, `formatAngka`), locale `id-ID` |
| NFR-03 | SRS-06/07 |
| NFR-04 | ENT-34 untuk data dasar, baris, impor, persetujuan; ENT-27 untuk persetujuan |
| NFR-05 | SRS-03 |
| NFR-06 | SRS-23; di sisi PDO: batas waktu & mode "anggaran tidak tersedia" (SRS PDO) |
| NFR-07 | SRS-29, JOB-01 |
| NFR-08 | Tata letak mockup; tabel lebar dengan kolom pertama lengket dan gulir horizontal |
| NFR-09 | Aturan keselarasan di kepala dokumen (mockup acuan utama, K-40); PR wajib mencantumkan kode FR/BR/API yang diubah |
| NFR-10 | SRS-20/22, ENT-31, `meta.sumber_basi` |

**SRS-35 — Keamanan.** HTTPS saja; token MCP & kredensial akun layanan hanya di `.env` server; rate limit login
(5 percobaan/menit/IP); berkas impor disimpan di S3 privat dengan URL bertanda tangan; CORS hanya domain web RKAP.

**SRS-36 — Cadangan.** Backup PostgreSQL harian (retensi 30 hari) dan point-in-time recovery 7 hari, sama dengan PDO.

---

## 14. Uji & kriteria penerimaan

**SRS-50 — Uji integrasi MCP.** Untuk setiap baris SRS-21 berstatus *ada*: uji kontrak yang memanggil tool di
lingkungan staging dan memvalidasi skema jawaban. Untuk status *baru*: uji kontrak ditulis bersama tim pemilik
sebelum tool dirilis.

**SRS-51 — Kriteria penerimaan utama.**
1. Impor 11 berkas Excel RKAP 2027 + templat biaya umum menghasilkan pratinjau dengan selisih hitung ulang terlapor
   per baris; total setelah penyeragaman harga dapat dijelaskan baris per baris.
2. Total, ringkasan, dan pagu identik di layar, ekspor, dan `get_pagu` (NFR-05).
3. Alur persetujuan paralel lengkap: satu setuju → Disetujui Sebagian; tolak → Dikembalikan dan persetujuan gugur;
   dua setuju → Disahkan dan pagu tersedia di `get_pagu` < 1 menit.
4. Laporan arus kas per filter (Semua, tiap kebun, HO) sesuai SRS-30; filter HO tanpa pendapatan.
5. Saat salah satu MCP dimatikan, layar tetap terbuka dengan label "data per <waktu>".
6. Proyek tanam ulang disalin dari PMO (93 item, Rp 993.135.930 untuk proyek Sosa 2026), item dapat ditambah/dihapus,
   dan `get_wbd_proyek` mengembalikan versi Berlaku dengan kode item stabil.

---

## 15. Isu terbuka yang memengaruhi implementasi

| Isu PRD | Dampak di SRS | Perlakuan sementara |
| :--- | :--- | :--- |
| IS-03 | SRS-06 (Asisten/Kerani mengisi draf?) | Baca saja |
| IS-04 | ENT-07 tidak punya `blok_ref` | Anggaran per unit; volume per blok hanya di RKB |
| IS-05 | CALC-01 tanpa pembulatan kemasan | Tidak dibulatkan |
| IS-08 | SRS-27 templat traksi, investasi, HO, pendapatan | Templat menyusul; impor jenis itu dinonaktifkan |
| IS-09 | PHD tidak punya pusat biaya | Tidak dianggarkan di v1.0; sub-kategori PHD tidak diberi pagu |
| IS-10 | ENT-20 `unit_pdo_pengendali_ref` | Wajib diisi sebelum siap (SRS-33) |
| ~~IS-11~~ | MCP-13, ENT-32 | **Ditutup (K-33)** — akun pendapatan per unit kebun |
| ~~IS-12~~ | SRS-30 `rpl_sumber_realisasi` | **Ditutup — `pmo` (K-29)** |
| ~~IS-15~~ | ENT-04 unit `ternak` | **Ditutup (K-36)** — unit PDO `KP-Ternak` |
| ~~IS-16~~ | SRS-37 KPI `harga_bersih`, `potongan_sortasi_persen` | **Ditutup (K-37)** — field tambahan PNN-T-04 dan ENT-14 `target_potongan_sortasi` |
| ~~IS-17~~ | ENT-30/32 realisasi P2, P3, B3 | **Ditutup (K-36)** — dari Mekari lewat ENT-32 (`pos_anggaran_kode`), MCP-13 |
| IS-14 | Baris biaya umum tanpa sub-kategori PDO yang tepat | Dipetakan ke sub-kategori terdekat dan ditandai; pagu sub-kategori baru setelah SRS PDO `PDO-MST` diterapkan |

---

## Lampiran A — Ketertelusuran PRD → SRS → layar mockup

| PRD | SRS | Layar mockup (`index.html#/…`) |
| :--- | :--- | :--- |
| FR-DAT-01 | API-04, MCP-01/02 | Blok & Areal Statemen |
| FR-DAT-02/03 | API-10/11, MCP-05, ENT-15/16 | `areal` |
| FR-DAT-04/05 | API-12, ENT-09/10/11 | `kegiatan` |
| FR-DAT-06, BR-HRG-01/02 | API-13, ENT-12, MCP-07 | `harga` |
| FR-DAT-07, BR-HRG-04 | API-14, ENT-13 | `kegiatan` |
| FR-DAT-08, BR-PRD-02 | API-15, MCP-06, CALC-06 | `kalender` |
| FR-DAT-09, BR-PND-01 | API-16, ENT-14, CALC-07 | `kalender`, `produksi` |
| FR-IMP-01..07, BR-HRG-03 | API-40..44, SRS-27..29, ENT-24..26, JOB-01 | `impor` |
| FR-RKP-01 | API-20/21, CALC-04 | `rkap` |
| FR-RKP-02..06 | API-22..24, API-72, CALC-01/03/05 | `unit/KP` + drawer Level 2 + drawer *Tambah kelompok kegiatan* (K-42) |
| FR-RKP-07 | API-27, ENT-17, MCP-12 | `unit/KP` (fasing RKB) |
| FR-RKP-08/09, BR-PRD-01 | API-26, CALC-06/07 | `produksi` |
| FR-RKP-10/14, K-24 | API-28/29, ENT-20..22, MCP-10, RKT-03 | `unit/RPL-27` |
| FR-RKP-11, BR-HIT-08, K-26/27 | API-25, ENT-23, CALC-02, SRS-28 | `umum/KP` |
| FR-RKP-12, BR-HIT-05/06/07 | CALC-04 | `dasbor`, `rkap`, `unit/KP` |
| FR-RKP-13 | API-31, ENT-28 | drawer Level 2 |
| FR-VAL-01/02 | API-30, SRS-33/34 | `rkap` (status), `unit/KP` |
| FR-APR-01..04, BR-APR-*, BR-REV-* | API-32, API-50..55, SRS-25/26, ENT-27, CALC-09 | `persetujuan` |
| FR-PDO-01, BR-PGU-04 | CALC-08, ENT-29, RKT-01, SRS-23/24 | `pdo` (sisi PDO) |
| FR-PDO-02 | MCP-04 | `serapan` |
| FR-PDO-03..05, BR-PGU-01..03 | SRS PDO | `pdo` |
| FR-PDO-06, BR-PGU-05 | API-33..35, SRS-38, CALC-11, ERR-PMT-01..03 | `pemetaan` |
| FR-LAP-01 | API-60 | `dasbor` |
| FR-LAP-02 | API-61, SRS-31 | `serapan` |
| FR-LAP-03 | API-62, MCP-08/09 | `produksi` |
| FR-LAP-04 | API-65..67, SRS-32, JOB-04 | tombol Ekspor |
| FR-LAP-05/06 | API-64/55 | — |
| FR-LAP-07, BR-PND-02, BR-HO-01 | API-63, SRS-30, ENT-30, JOB-06, MCP-04/08/11/13/14 | `bulanan` |
| FR-LAP-08, BR-STR-01/02, BR-HIT-06/07, K-35 | API-70, SRS-37, CALC-04/10, ENT-35 | `anggaran` |
| FR-RKP-15, BR-TRK-01 | SRS-09 (`INN`, `PDL`, `HBB`, `TRN`, `PTR`), ENT-04 `ternak`, CALC-02 | `rkap`, `anggaran` (Ternak) |
| FR-RKP-16 | SRS-09a, ENT-06/09/23, API-71 | `anggaran` (rincian pos) |
| NFR-01..10 | §13 | — |

## Lampiran B — Permintaan perubahan ke Aplikasi Panen dan Aplikasi PMO

**Rincian lengkap kini ada di SRS tersendiri** — `specs/SRS_Tool_MCP_Panen_v1.0.md` (B-1..B-4, B-8) dan
`specs/SRS_Tool_MCP_PMO_v1.0.md` (B-5..B-7); kontrak tool MCP PDO di `specs/SRS_Tool_MCP_PDO_v1.0.md`. Tabel di bawah
hanya ringkasan; bila berbeda, SRS tool yang berlaku.

| Kode | Aplikasi | Perubahan | Keluaran minimum |
| :--- | :--- | :--- | :--- |
| B-1 | Panen | Tool `list_blok(unit, tahun?)` | `[{id, kode_blok, unit, tahun_tanam, luas_ha, pokok, status (TM/TBM/…), aktif}]`; komposisi pokok (produktif, sisipan, jantan, mati) bila tersedia (FR-DAT-02) |
| B-2 | Panen | Tool `list_hari_libur(tahun)` | `[{tanggal, nama, jenis}]` |
| B-3 | Panen | Tool `list_tarif_pekerjaan(unit, tahun?)` | `[{kode_pekerjaan, nama, satuan, tarif, berlaku_mulai}]` |
| B-4 | Panen | Target produksi dibaca dari `barumun-rkap.get_target_produksi` (RKT-02); tabel TargetProduksi tidak diisi manual setelah RKAP 2027 Disahkan | — |
| B-5 | PMO | Tool `get_wbd(project, baseline?)` | `{proyek, baseline, kelompok: [{kode, nama, item: [{id, kode, uraian, satuan, volume, tarif, biaya, mulai, selesai}]}]}` — memuat satuan & volume yang belum ada di tool `find_tasks` |
| B-6 | PMO | Impor WBD dari `barumun-rkap.get_wbd_proyek` (RKT-03) sebagai baseline proyek; kode item dipertahankan; impor ulang untuk revisi menghasilkan baseline baru | — |
| B-7 | PMO | Perbaikan data proyek Tanam Ulang Sosa 2026: kode "1.6" → "I.6", kode I.3 dipakai dua item, kelompok IV kosong | — |
| B-8 | Panen | Penyesuaian data dasar dengan Excel RKAP 2027 (blok BN/JM, luas/pokok KP II A & II C, nama blok TBM KP) — IS-13/K-22 | — |

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-04 | SRS-31, API-61, MCP-04: angka `ditransfer` (transfer HO ke kebun) di laporan serapan. |
| 1.0 | 2026-12-04 | SRS-04: sidebar dapat disembunyikan (NFR-12). |
| 1.0 | 2026-12-04 | SRS-04: menu samping NFR-11 (Overview, Penyusunan) dan mode Presentasi sebagai lapisan klien; SRS-30: mode Presentasi tabel ringkasan per bulan. |
| 1.0 | 2026-12-04 | SRS-37, API-70: `rinci` per item biaya dengan nilai per unit; `tampilan=unit` memuat Rp/ha TM dan Rp/kg TBS per unit, unit tanpa nilai `terisi: false` (mode Presentasi FR-LAP-08). |
| 1.0 | 2026-12-04 | SRS-37: pos per filter (unit kebun tanpa C3; kebun termasuk C3 proyek di lokasinya; proyek hanya C3) dan susunan ekspor Excel per lembar. |
| 1.0 | 2026-12-04 | K-37: ENT-14 `target_potongan_sortasi`; MCP-08 field berat kirim & potongan; SRS-37 KPI potongan sortasi & harga bersih; IS-16 ditutup. |
| 1.0 | 2026-12-04 | K-36: ENT-30/32 jenis pendapatan lain-lain, ternak, beban bunga & `pos_anggaran_kode`; MCP-13 seluruh realisasi pendapatan dari Mekari; SRS-30; IS-15 dan IS-17 ditutup (unit `KP-Ternak`). |
| 1.0 | 2026-12-04 | K-35 struktur pos anggaran OPEX/CAPEX: ENT-04 jenis `ternak`; ENT-06/09/23 `pos_anggaran`; ENT-35 baru; SRS-09 pusat biaya `INN`, `PDL`, `HBB`, `PTR` dan `TRN` hanya di unit ternak; SRS-09a pos default; CALC-02, CALC-04 (OPEX/CAPEX, HPP lapangan, COP kebun, laba tanpa CAPEX, EBITDA), CALC-08, CALC-10 baru; API-21, API-60; API-70/71 baru; SRS-30 biaya OPEX/CAPEX; SRS-33 syarat (7); SRS-37 baru; ERR-RKP-04; IS-15–17; Lampiran A. |
| 1.0 | 2026-12-02 | SRS tool MCP PDO, Panen, PMO terbit; SRS-21 MCP-08/MCP-11 memakai tool baru `get_realisasi_bulanan` dan `get_realisasi_biaya_bulanan`; Lampiran B merujuk SRS tool. |
| 1.0 | 2026-12-07 | **K-43**: ENT-14 — `umk`, `faktor_upah_mandor`, `kenaikan_upah` bukan kunci asumsi RKAP; tidak diterima API-16 dan tidak ditampilkan di blok `asumsi` API-70. |
| 1.0 | 2026-12-07 | **K-42**: ENT-06 `kegiatan_id`; API-72 kelompok kegiatan lewat layar dari master kegiatan; ERR-RKP-05. |
| 1.0 | 2026-12-07 | **K-41**: SRS-09 unit `ternak` boleh `GSK`/`BUM`; SRS-09a `GSK`/`BUM` unit ternak → `T`; API-16 harga TBS & target potongan sortasi hanya untuk kebun ber-unit penghasil TBS (422 `kebun_kode`); SRS-04 nama menu *Kalender Kerja & Asumsi Data Keuangan*. |
| 1.0 | 2026-12-07 | **K-40**: aturan keselarasan & NFR-09 — mockup acuan utama; SRS disesuaikan mengikuti mockup. |
| 1.0 | 2026-12-06 | **K-39**: layar Pemetaan Sub-kategori PDO — API-33/34/35, SRS-38, CALC-11, `ERR-PMT-01..03`. Manajer Keuangan dapat memindahkan `subkategori_ref` baris anggaran pada versi *Berlaku* tanpa revisi; nilai anggaran dijaga tetap (BR-PGU-05). |
| 1.0 | 2026-12-06 | **K-38** (kebun = lokasi fisik yang beranggaran sendiri): SRS-30/API-63 — `kebun:BNG` tidak lagi ada; kebun ber-unit jamak hanya KP (KP, KP-Ternak) dan SS (SS, SS-RPL); BN dan JM kebun terpisah. Tidak ada perubahan skema: `harga_satuan`, `asumsi_tahunan`, dan `rkap_unit.kebun_kode` sudah berkunci pada `kebun_kode` yang dibaca dari `estates` PDO. |
| 1.0 | 2026-12-02 | K-34: API-63/SRS-30 filter `unit:<kode>` — anggaran & realisasi BN dan JM terpisah. |
| 1.0 | 2026-12-02 | K-33: ENT-32 pemetaan unit ↔ akun pendapatan Mekari (BN dan JM terpisah); MCP-13 memakai mutasi akun (general ledger); IS-11 ditutup. |
| 1.0 | 2026-12-02 | Disunting di tempat dari review kepatuhan kode (K-28–K-32): API-07, API-32, API-45..47, API-66..69 disahkan; ERR-HTTP-*; SRS-05 langkah 4 (PDO-API-08); SRS-06 ADMIN & STAFF; ENT-15; CALC-05 (f) `wbd`, CALC-08, CALC-09 lintas tahun; SRS-12 checkpoint; SRS-21 klarifikasi server MCP yang sudah berjalan; SRS-22 `/internal/versi` & pembatasan tool per klien; SRS-29a; SRS-30 tutup/buka periode & baris belum terpetakan; API-60 versi dasbor; IS-12 ditutup. |
| 1.0 | 2026-11-27 | Terbit pertama, diturunkan dari PRD v1.0 dan mockup v0.1 atas instruksi pemilik produk. |
