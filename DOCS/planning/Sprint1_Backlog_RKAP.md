# Sprint 1 Backlog — Penyempurnaan RKAP (perubahan dokumen 4 Desember 2026)

| | |
| :--- | :--- |
| **Sprint** | 1 — Penyempurnaan RKAP |
| **Sumber** | Semua revisi dokumen tanggal **2026-12-04** di `DOCS/CURRENT.md` (Riwayat) |
| **Acuan** | PRD v1.0 · SRS RKAP v1.0 · SRS Penyempurnaan PDO v1.0 · SRS Tool MCP PDO/Panen v1.0 · Mockup v0.1 (`design/mockup/index.html`) |
| **Pelaksana** | Claude Code di repo `barumun-rkap` (lihat `planning/Sprint1_Planning_RKAP.md`) |
| **Status** | Siap dikerjakan |

> **Cara membaca.** Setiap story merujuk kode PRD/SRS yang menjadi kebenaran. Detail perilaku **tidak** diulang
> di sini — baca pasal yang dirujuk dan layar mockup terkait. Bila backlog dan dokumen berbeda, **dokumen menang**
> (SRS untuk detail teknis, PRD untuk perilaku bisnis, mockup untuk tata letak); catat sebagai isu di `DOCS/issues/`.

## Kondisi kode saat backlog ditulis

- Belum ada halaman **Anggaran Tahunan** (`#/anggaran`) dan endpoint **API-70/71**; `routes/laporan.php` baru memuat
  `dasbor`, `serapan`, `produksi`, `arus-kas`, `konsolidasi`.
- Struktur **pos anggaran OPEX/CAPEX (K-35)** belum ada di skema maupun mesin hitung (`pos_anggaran`, ENT-35).
- Navigasi web (`apps/web/src/App.tsx`) masih satu grup **RKAP**; label "RKAP" dan "Anggaran Unit".
- Serapan (`LaporanRkap::serapan`, `Laporan.tsx`) memakai `anggaran`, `pengajuan`, `realisasi` — belum `ditransfer`.
- Fixture `tests/Fixtures/mcp/barumun-pdo/budget_usage.json` belum memuat field `ditransfer`.

## Ringkasan

| ID | Story | Epic | Poin | Prioritas | Bergantung pada |
| :--- | :--- | :--- | :---: | :---: | :--- |
| S1-01 | Master & skema pos anggaran OPEX/CAPEX | A | 8 | Wajib | — |
| S1-02 | Mesin hitung OPEX/CAPEX, COP kebun, laba, EBITDA | A | 8 | Wajib | S1-01 |
| S1-03 | Pos baru: pendapatan lain-lain, investasi non-tanaman, beban bunga, unit Ternak | A | 5 | Wajib | S1-01 |
| S1-04 | Dasbor, Draft RKAP, dan arus kas dipisah OPEX/CAPEX | A | 5 | Wajib | S1-02 |
| S1-05 | API-70 Anggaran Tahunan (pos, unit, bulan, rinci, KPI) | B | 8 | Wajib | S1-02, S1-03 |
| S1-06 | Layar Anggaran Tahunan + rincian per item biaya | B | 5 | Wajib | S1-05 |
| S1-07 | Ekspor Excel Anggaran Tahunan per lembar | B | 3 | Wajib | S1-05 |
| S1-08 | Mode Presentasi — Anggaran per pos | B | 5 | Wajib | S1-06 |
| S1-09 | Mode Presentasi — Ringkasan per bulan | C | 3 | Wajib | S1-04 |
| S1-10 | Menu Overview / Penyusunan (NFR-11) | C | 2 | Wajib | S1-06 |
| S1-11 | Sidebar dapat disembunyikan (NFR-12) | C | 2 | Wajib | S1-10 |
| S1-12 | Gaya tabel seragam (header, garis kolom, selang-seling) | C | 3 | Wajib | — |
| S1-13 | Serapan vs PDO: angka *Ditransfer* | D | 3 | Wajib | — |
| S1-14 | KPI potongan sortasi & harga bersih (K-37) | B | 3 | Sebaiknya | S1-05 |
| X-01 | **Eksternal** — PDO: `ditransfer` di PDO-API-04/05 & PDO-MCP-03 | D | — | Prasyarat live | tim `barumun-pdo` / `mcp-pdo` |
| X-02 | **Eksternal** — Panen: field PNN-T-04 (berat kirim & potongan) | B | — | Prasyarat live | tim Aplikasi Panen / `mcp-panen` |
| | **Total (repo ini)** | | **63** | | |

Epic: **A** Struktur pos anggaran (K-35/K-36) · **B** Anggaran Tahunan (FR-LAP-08) · **C** Navigasi & tampilan ·
**D** Serapan vs PDO.

---

## Epic A — Struktur pos anggaran OPEX/CAPEX (K-35, K-36)

### S1-01 · Master & skema pos anggaran OPEX/CAPEX — 8 poin
**Sebagai** Admin/penyusun **saya ingin** setiap kelompok kegiatan punya pos anggaran **agar** RKAP dapat disajikan
dalam struktur Pendapatan → OPEX → EBITDA → CAPEX.

Acuan: PRD BR-STR-01, FR-RKP-16, BR-TRK-01 · SRS ENT-04 (jenis `ternak`), ENT-06/09/23 (`pos_anggaran_*`), **ENT-35**,
SRS-09 (pusat biaya `INN`, `PDL`, `HBB`, `PTR`, `TRN`), **SRS-09a** (pos default), SRS-33 syarat (7), ERR-RKP-04,
**API-71**, API-12 (`kegiatan.pos_anggaran_default`) · Mockup `#/anggaran`, `#/kegiatan`.

Kriteria penerimaan:
1. Migrasi ENT-35 + kolom `pos_anggaran_kode` (ENT-06) dan `pos_anggaran_default` (ENT-09) dapat di-rollback;
   seeder memuat pos P1–P3, A1–A6, T, B1–B3, C1–C4 sesuai BR-STR-01.
2. Kelompok baru otomatis mendapat pos default SRS-09a; `GET/PUT /kelompok/{id}/pos-anggaran` (API-71) hanya ADMIN,
   diaudit (`AuditLog::append`).
3. Unit dengan kelompok tanpa `pos_anggaran_kode` tidak *siap* (SRS-33 syarat 7) dan menghasilkan ERR-RKP-04.
4. Uji: pemetaan default Pemeliharaan TM (pupuk & jangkos → A3; jalan & parit → A5; gaji mandor, pemeliharaan
   tanaman, tunas, lain-lain → A4), API-71 peran & audit, SRS-33 (7).

### S1-02 · Mesin hitung OPEX/CAPEX, COP kebun, laba, EBITDA — 8 poin
Acuan: PRD BR-HIT-05/06/07 · SRS CALC-02, **CALC-04**, CALC-08, **CALC-10** · `App\Domain\Hitung` (NFR-05: web tidak
menghitung ulang).

Kriteria penerimaan:
1. CALC-04: OPEX (A1–A6 + T + B), CAPEX (C1–C4, **tidak** masuk laba rugi), HPP lapangan, **COP kebun** = A1–A6 ÷ kg,
   laba = pendapatan − OPEX, EBITDA konsolidasi dan laba sebelum penyusutan & pajak.
2. CALC-10: Rp/ha TM, Rp/kg TBS, % pendapatan per pos sesuai aturan pos per jenis unit (SRS-37).
3. Uji unit per CALC dengan angka mockup KP/BN/JM (mis. COP KP = 1.020/kg; laba KP = Rp 6,98 M).

### S1-03 · Pos baru FR-RKP-15 dan unit Ternak — 5 poin
Acuan: PRD **FR-RKP-15** (a–d), BR-TRK-01, BR-HO-01, K-36 (`KP-Ternak`) · SRS ENT-04, API-21, CALC-02 · Mockup
`#/unit/KP-Ternak`, `#/rkap`.

Kriteria penerimaan:
1. Pendapatan lain-lain per unit kebun (item per baris, nominal per bulan seperti BR-HIT-08, tanpa sub-kategori PDO).
2. Investasi non-tanaman per unit (termasuk HO), dipetakan ke sub-kategori PDO.
3. Beban bunga & bank di HO, nominal per bulan.
4. Unit Ternak `KP-Ternak`: pusat biaya `TRN` hanya di unit ternak; tampil di daftar RKAP dengan kolom relevan saja.

### S1-04 · Dasbor, Draft RKAP, dan arus kas dipisah OPEX/CAPEX — 5 poin
Acuan: PRD FR-LAP-01 (kartu Produksi, Pendapatan, OPEX, COP, Laba/EBITDA, CAPEX), FR-RKP-01 (kolom), FR-LAP-07
(biaya OPEX/CAPEX), K-36 (realisasi pendapatan lain/ternak/bunga dari Mekari) · SRS API-60, SRS-30, MCP-13 ·
Mockup `#/dasbor`, `#/rkap`, `#/bulanan`.

Kriteria penerimaan:
1. Kartu dasbor dan kolom daftar unit (Draft RKAP) mengikuti urutan PRD; Ternak & HO hanya kolom relevan.
2. Arus kas: bagian BIAYA dipisah **Biaya operasional (OPEX)** dan **Investasi (CAPEX)**, masing-masing bersubtotal;
   total biaya = OPEX + CAPEX; posisi cash tetap dikurangi CAPEX.
3. Realisasi pendapatan lain-lain, ternak, dan beban bunga diambil dari MCP-13 (fixture Mekari diperluas).

---

## Epic B — Anggaran Tahunan (FR-LAP-08)

### S1-05 · API-70 Anggaran Tahunan — 8 poin
Acuan: PRD **FR-LAP-08**, BR-STR-01/02 · SRS **API-70**, **SRS-37**, CALC-10.

Kriteria penerimaan:
1. `GET /laporan/anggaran-tahunan?tahun=&filter=semua|kebun:<kode>|unit:<kode>|ho|ternak&tampilan=pos|unit|bulan&rinci=<pos>`.
2. Versi sama dengan API-60 (Berlaku; bila belum, Draf terakhir + `label_versi`).
3. Aturan pos per filter SRS-37 (HO: B1–B3 & C4; Ternak: P3, T, C4; unit kebun tanpa B, T, C3; kebun + C3 proyek di
   lokasinya; EBITDA hanya `filter=semua`). Pos tanpa nilai: `nilai: 0`, `terisi: false`.
4. **`rinci=<pos>` dikelompokkan per item biaya** (`pusat_biaya` › `kelompok`, lintas unit) dengan `nilai` subtotal
   dan `unit[]` {`unit`, `nilai`} di bawahnya.
5. **`tampilan=unit`**: setiap sel unit memuat `nilai`, `rp_ha` (÷ luas TM unit), `rp_kg` (÷ kg TBS unit); kolom total
   juga `persen_pendapatan`; unit tanpa nilai tetap dikirim dengan `terisi: false`.
6. Blok `asumsi` dan `kpi` sesuai SRS-37 (KPI K-37 di S1-14).
7. Uji fitur: setiap filter, setiap tampilan, `rinci`, cakupan unit & peran, versi Draf vs Berlaku.

### S1-06 · Layar Anggaran Tahunan + rincian per item biaya — 5 poin
Acuan: PRD FR-LAP-08 · SRS-37 · Mockup **`#/anggaran`** (kartu Tampilan, Asumsi dasar, KPI, tabel *Anggaran per pos*).

Kriteria penerimaan:
1. Urutan blok: Asumsi dasar → Pendapatan → OPEX → EBITDA → CAPEX → KPI; filter Konsolidasi / kebun / unit / Ternak / HO.
2. Klik pos membuka **item biaya** (pusat biaya › kelompok) dengan subtotal; **unit menjadi baris di bawah item**
   (pada filter satu unit, hanya baris item).
3. Opsi *Unit sebagai kolom* dan tampilan 12 bulan; label "belum diisi" untuk pos/unit kosong.
4. Vitest: urutan blok, buka/tutup pos, pengelompokan item → unit.

### S1-07 · Ekspor Excel Anggaran Tahunan per lembar — 3 poin
Acuan: PRD FR-LAP-08 (Ekspor Excel) · SRS-37 (Ekspor), API-65 (`laporan = anggaran-tahunan`).

Kriteria penerimaan: satu berkas; lembar `Konsolidasi` → `Kebun <nama>` (kebun > 1 unit) → satu lembar per unit
(≤ 31 karakter); kolom Pos, Uraian, Rp setahun, Rp/ha TM, Rp/kg TBS, % pendapatan; baris rincian
`unit › pusat biaya › kelompok`; judul memuat tahun, kode & status versi. PDF mengikuti layar.

### S1-08 · Mode Presentasi — Anggaran per pos — 5 poin
Acuan: PRD FR-LAP-08 (tombol **Presentasi**) · SRS-04 (lapisan layar penuh di klien, tanpa endpoint baru), SRS-37
`tampilan=unit` · Mockup `#/anggaran` → tombol **⛶ Presentasi**.

Kriteria penerimaan:
1. Tombol di kartu *Anggaran per pos* membuka tampilan **layar penuh** (Fullscreen API; bila ditolak peramban,
   tetap tampil sebagai lapisan penuh jendela).
2. **Satu tabel**: baris = pos + item biaya; kolom = setiap unit × {Rp jt, Rp rb/ha TM, Rp/kg TBS}, lalu Total ×
   {Rp, Rp/ha, Rp/kg, % pendapatan}. Kolom pos menempel di kiri, header menempel di atas.
3. **Unit tanpa data tetap tampil** dengan label "belum diisi" dan sel kosong (`—`).
4. Pos dapat dibuka/ditutup; tombol Buka semua / Tutup semua; **Esc** atau tombol Keluar menutup; pindah menu juga
   menutup mode presentasi.
5. Vitest: masuk/keluar (Esc), jumlah kolom per unit, unit kosong tampil.

---

## Epic C — Navigasi & tampilan

### S1-09 · Mode Presentasi — Ringkasan per bulan — 3 poin
Acuan: PRD FR-LAP-07 (tombol Presentasi) · SRS-30, SRS-04 · Mockup `#/bulanan` → **⛶ Presentasi**.

Kriteria penerimaan: tabel arus kas layar penuh dengan susunan sama (bulan × Anggaran/Realisasi/Selisih, total s.d.,
anggaran setahun); di dalam mode presentasi filter kebun / unit / HO dan *Rinci per unit* tetap dapat diubah
(memanggil ulang API-63 dengan parameter yang sama); Esc menutup. Komponen layar penuh dipakai bersama dengan S1-08.

### S1-10 · Menu Overview / Penyusunan — 2 poin
Acuan: PRD **NFR-11** · SRS-04 · Mockup sidebar.

Kriteria penerimaan:
1. Grup **Overview**: Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Anggaran & Realisasi.
2. Grup **Penyusunan**: Draft RKAP, Produksi & Pendapatan, Impor Excel, Persetujuan.
3. Lalu Pengendalian, Data Dasar (dan Integrasi untuk peran yang berhak — tetap seperti sekarang).
4. Judul layar: "Draft RKAP <tahun>" (dulu "RKAP"), "Anggaran per Unit/Kebun — <unit>" (dulu "Anggaran Unit").
5. *Gaji & Biaya Umum* mengikuti mockup (dibuka dari Anggaran per Unit/Kebun, `#/umum/<unit>`); bila tetap perlu
   menu sendiri, buka isu — NFR-11 tidak mencantumkannya.
6. Peta Layar (`PetaLayar.tsx`) dan `App.test.tsx` diperbarui.

### S1-11 · Sidebar dapat disembunyikan — 2 poin
Acuan: PRD **NFR-12** · SRS-04 (`localStorage` `rkap.sideOff`) · Mockup tombol **☰** di bilah atas.

Kriteria penerimaan: tombol ☰ dan pintasan Ctrl/⌘ + B (tidak aktif saat fokus di input/select/textarea)
menyembunyikan/menampilkan sidebar; pilihan diingat di peramban; saat tersembunyi **konten melebar penuh dengan
margin kiri = kanan** (tanpa batas lebar maksimum); label tombol & `aria-label` berganti Sembunyikan/Tampilkan menu.

### S1-12 · Gaya tabel seragam — 3 poin
Acuan: SRS-04 (mockup acuan normatif tata letak) · Mockup CSS: `table th`, `table td`, `stripeTables()`.

Kriteria penerimaan (berlaku untuk **semua** tabel aplikasi):
1. Header hijau tua `#0f6b45`, teks putih; pemisah kolom header putih transparan; garis bawah header `#0c3d2c`.
2. Garis kolom & baris data `#8fa396`; kolom terakhir tanpa garis kanan; pemisah grup kolom (mis. per bulan) 2 px.
3. Baris data **selang-seling** putih / `#eef1ee`, **dihitung per tabel hanya dari baris data** — baris judul
   kelompok (`grp`) dan total (`tot`) dilewati, hitungan berlanjut di bawahnya; baris terpilih tetap kuning; baris
   yang dapat diklik disorot `#e3f1e8` saat hover.
4. Diterapkan lewat `style.css` + satu komponen/utilitas bersama (bukan per layar); Vitest untuk utilitas zebra.

---

## Epic D — Serapan vs PDO

### S1-13 · Serapan vs PDO: angka *Ditransfer* — 3 poin
Acuan: PRD **FR-PDO-02**, **FR-LAP-02** · SRS **SRS-31**, API-61, MCP-04 (`ditransfer`) · SRS Tool MCP PDO
PDO-MCP-03 · Mockup `#/serapan`.

Kriteria penerimaan:
1. `McpClient`/fixture `budget_usage.json` memuat `ditransfer` (≤ `final`); kontrak MCP diperbarui.
2. API-61 mengirim `ditransfer` per bulan dan total; urutan kolom layar: Anggaran setahun, Pagu s.d., Pengajuan,
   **Ditransfer**, Realisasi, Serapan, Status. Bila pengajuan > ditransfer, tampil keterangan "belum <selisih>".
3. Kartu ringkasan **Ditransfer s.d. <bulan>** (nilai, % dari pengajuan, belum ditransfer).
4. **Toleran sebelum X-01 rilis:** bila field tidak ada di respons PDO → `null`, layar menulis `—` dengan catatan
   sumber; tidak galat.
5. Bulan pengelompokan = bulan periode PDO (PDO ditutup tiap akhir bulan; dana ditransfer pada bulan PDO-nya).

---

## Story tambahan

### S1-14 · KPI potongan sortasi & harga bersih (K-37) — 3 poin
Acuan: PRD BR-STR-02, FR-DAT-09 (target potongan sortasi) · SRS ENT-14 `target_potongan_sortasi`, MCP-08 (field
berat kirim & potongan), SRS-37 KPI · Mockup `#/anggaran` kartu *KPI kebun penjual TBS*.

Kriteria penerimaan: target per kebun dapat diisi di Asumsi; KPI anggaran dihitung; realisasi `null` sampai X-02
tersedia (ditampilkan "belum ditetapkan"/`—`).

---

## Ketergantungan eksternal (tidak dikerjakan di repo ini)

| ID | Pekerjaan | Pemilik | Acuan | Dampak bila belum siap |
| :--- | :--- | :--- | :--- | :--- |
| X-01 | Tambah `ditransfer` di `GET /integration/budget-usage` dan tool `budget_usage` | Tim `barumun-pdo` & `mcp-pdo` | SRS Penyempurnaan PDO PDO-API-04/05; SRS Tool MCP PDO PDO-MCP-03 | S1-13 tampil `—` di staging/produksi (fixture tetap lulus) |
| X-02 | Field berat kirim & potongan sortasi (PNN-T-04) | Tim Aplikasi Panen & `mcp-panen` | SRS Tool MCP Panen PNN-T-04 | Realisasi KPI S1-14 `null` |

Claude Code menulis status kedua dependensi ini di handover akhir sprint; bila perlu tindak lanjut, buat
`DOCS/issues/Isu_PDO_Ditransfer_BudgetUsage.md` / `Isu_Panen_Potongan_Sortasi.md` dengan templat `ISSUE.md`.

## Di luar cakupan sprint

- Perubahan kontrak/versi dokumen (PRD, SRS, mockup tidak disunting oleh pelaksana — aturan AGENTS.md).
- Deploy staging/produksi dan uji penerimaan pengguna.
- Templat HO & data Sosa (K-12) — tetap "belum diisi".
