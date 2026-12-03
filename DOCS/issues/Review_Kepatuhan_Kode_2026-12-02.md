# To-do Codex — Penyelarasan Kode dengan PRD/SRS v1.0

**Tanggal**: 2026-12-02 · **Basis kode**: `main` setelah Fase 7
**Acuan**: `DOCS/product/PRD_Barumun_RKAP_v1.0.md`, `DOCS/specs/SRS_Barumun_RKAP_v1.0.md`, `DOCS/specs/SRS_Penyempurnaan_PDO_v1.0.md`, `DOCS/specs/SRS_Tool_MCP_*_v1.0.md` (kontrak tool untuk fixture/fake), `DOCS/design/mockup/index.html` (sudah memuat keputusan K-28–K-34).

Aturan kerja tetap mengikuti `DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md`. Kerjakan semua tugas di bawah, tandai `[x]` bila
selesai, lalu tulis `DOCS/handover/Handover_RKAP_Penyelarasan_<tanggal>.md`.

---

## 1. Integrasi realisasi

- [x] **KD-01 — Realisasi produksi & pendapatan SP dari Aplikasi Panen** (SRS-21 MCP-08/09, SRS-30, API-62)
  - Panggil `barumun-panen.get_realisasi_bulanan` (SRS Tool MCP Panen PNN-T-04) per unit; selama belum tersedia pakai `get_production_summary` per bulan (PNN-K-01). Harga: `get_harga_tbs_trend`. Tambahkan ke daftar izin `McpClient`.
  - Isi ENT-30 (`produksi_kg`, `pendapatan_sp`) lewat JOB-06; hapus jalan pintas "hanya baca snapshot".
  - Uji kontrak skema (SRS-50).
- [x] **KD-02 — Realisasi biaya tanam ulang dari PMO** (SRS-21 MCP-11, SRS-30)
  - Panggil `barumun-pmo.get_realisasi_biaya_bulanan` (SRS Tool MCP PMO PMO-T-02); total dicek terhadap `budget_vs_realization`; simpan ke ENT-30 `biaya_pmo` per bulan.
  - `rpl_sumber_realisasi = pmo`: unit RPL dikecualikan dari realisasi PDO.
- [x] **KD-03 — Realisasi RKB** (FR-RKP-07, SRS-21 MCP-12)
  - Panggil `barumun-panen.get_pemeliharaan_vs_rencana`; tampilkan kolom realisasi di layar RKB.
- [x] **KD-05 — Pendapatan Mekari per unit** (ENT-32, SRS-21 MCP-13)
  - Buat ENT-32 `mekari_pemetaan` (unit ↔ akun pendapatan; BN dan JM terpisah) + layar pemetaan (ADMIN/MANAJER_KEUANGAN, diaudit); daftar akun dari `mekari-jurnal.accounts_list`.
  - Realisasi pendapatan transfer unit = mutasi akun per bulan dari `mekari-jurnal.general_ledger_get_api_v1_general_ledger`.
  - Isi baris "Pendapatan — Mekari"; kebun = Σ unit, Semua = Σ seluruh unit; unit belum dipetakan → "belum dipetakan".

## 2. Akses dan sesi

- [x] **KD-07 — STAFF_KEUANGAN & STAFF_PURCHASING melihat semua unit** (SRS-06)
  - Hapus pembatasan cakupan unit untuk dua peran ini (API & web).
- [x] **KD-08 — Penyegaran akses per jam** (SRS-05 langkah 4, JOB-03, SRS PDO PDO-API-08)
  - Panggil `GET {PDO}/api/v1/integration/users/{id}/access` dengan akun `INTEGRASI_RKAP` saat endpoint tersedia (dapat dinyalakan lewat konfigurasi).
  - Pertahankan perilaku sekarang (sesi ditutup setelah 60 menit) sebagai cadangan.

## 3. Pengaturan dan data dasar

- [x] **KD-04 — Tabel `pengaturan` (ENT-33)** (SRS-34, SRS-29a, SRS-30)
  - Kunci `kewajaran_ambang_persen` (default 20) dan `rpl_sumber_realisasi` (default `pmo`); diubah oleh ADMIN/MANAJER_KEUANGAN, diaudit.
  - Ganti angka 20% yang tertulis di `ValidasiRkap` dan pembacaan `.env` untuk sumber RPL.
- [x] **KD-14 — Ambang anomali harga impor dari `pengaturan`** (SRS-29a) — pakai `kewajaran_ambang_persen`.
- [x] **KD-06 — Daftar tahun anggaran** (API-07, FR-RKP-01)
  - Buat `GET /tahun`; pemilih tahun di header membaca dari endpoint ini (hapus 2027/2026 yang tertulis di kode).

## 4. Perhitungan dan laporan

- [x] **KD-10 — Fasing WBD (f)** (CALC-05 f, CALC-08)
  - Item WBD dibagi rata dari bulan rencana mulai s.d. bulan rencana selesai; tanpa jadwal → bulan pertama proyek. Dipakai di pohon anggaran dan pagu.
- [x] **KD-11 — Banding versi lintas tahun** (CALC-09)
  - Tanpa `asal_baris_id` bersama: cocokkan per (pusat biaya, kegiatan/bahan, uraian); baris tanpa pasangan → tambah/hapus.
- [x] **KD-09 — Dasbor tanpa versi Berlaku** (API-60, FR-LAP-01)
  - Penyusun & penyetuju: tampilkan Draf terakhir dengan `label_versi = "Draf — belum disahkan"`; peran lain: `versi = null` + keterangan.
- [x] **KD-13 — Tutup kembali periode realisasi** (API-69, SRS-30)
  - Buat `POST /laporan/realisasi/tutup` (MANAJER_KEUANGAN, diaudit); kolom `dibuka_manual` di `realisasi_periode`; JOB-06 tidak menutup periode yang dibuka manual.
- [x] **KD-16 — Filter per unit di Anggaran & Realisasi** (API-63, SRS-30)
  - Tambah `filter=unit:<kode>`; semua bagian (pendapatan, biaya, posisi cash) dan kartu dihitung untuk unit itu.
  - Web: pilihan "Semua unit kebun / Unit BN / Unit JM" saat filter kebun dipilih (lihat mockup layar `bulanan`).

## 5. Impor

- [x] **KD-12 — Data non-biaya pada impor** (SRS-29a, FR-IMP-08)
  - Areal: tidak disimpan (luas/pokok hanya pembanding di pratinjau).
  - Histori produksi → ENT-19 (`sumber = impor_excel`).
  - Rencana produksi (ENT-18) dan RKB (ENT-17): menimpa versi Draf/Dikembalikan setelah konfirmasi penyusun, dalam satu transaksi dengan simpan biaya.

## 6. Dokumentasi di kode

- [x] **KD-15 — Rujukan kode SRS untuk endpoint yang baru disahkan** (NFR-09)
  - Beri komentar kode: API-07, API-32 (`GET /versi`), API-45..47 (riwayat/unduh/batal impor), API-66..69 (status/unduh ekspor, buka ulang/tutup periode), `ERR-HTTP-<status>`.
  - Hapus komentar "menunggu keputusan" untuk isu yang sudah diputuskan, lalu ubah status berkas isu terkait di `DOCS/issues/` menjadi **Status: Diputuskan (K-28–K-34)**.

---

**Selesai bila**: semua kotak tercentang, test & lint hijau, handover ditulis, tidak ada perubahan pada PRD/SRS/mockup/`DOCS/data`.
