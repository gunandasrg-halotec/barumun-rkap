# CURRENT — Versi Dokumen yang Berlaku

Daftar ini adalah acuan tunggal versi dokumen Aplikasi RKAP Barumun. Berkas yang tidak tercantum di
sini tidak berlaku untuk implementasi.

| Dokumen | Berkas berlaku | Versi | Status | Tanggal |
| :--- | :--- | :--- | :--- | :--- |
| PRD | `product/PRD_Barumun_RKAP_v1.0.md` | 1.0 | BASELINE — ditetapkan pemilik produk | 2026-11-27 |
| Mockup | `design/mockup/index.html` (satu berkas HTML) | 0.1 | Acuan PRD v1.0 | 2026-11-27 |
| SRS RKAP | `specs/SRS_Barumun_RKAP_v1.0.md` | 1.0 | BASELINE — turunan PRD v1.0 | 2026-11-27 |
| SRS Penyempurnaan PDO | `specs/SRS_Penyempurnaan_PDO_v1.0.md` | 1.0 | BASELINE — turunan PRD v1.0 | 2026-11-27 |
| SRS Tool MCP PDO | `specs/SRS_Tool_MCP_PDO_v1.0.md` | 1.0 | BASELINE | 2026-12-02 |
| SRS Tool MCP Panen | `specs/SRS_Tool_MCP_Panen_v1.0.md` | 1.0 | BASELINE | 2026-12-02 |
| SRS Tool MCP PMO | `specs/SRS_Tool_MCP_PMO_v1.0.md` | 1.0 | BASELINE | 2026-12-02 |
| Dataset | lihat `data/README.md` | — | — | — |

## Keputusan yang berlaku

| Berkas | Isi |
| :--- | :--- |
| `decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` | K-01–K-05: aplikasi terpisah tanpa data ganda, cakupan lengkap, kontrol per sub-kategori, perapian master PDO, 2 level anggaran + penyusun/penyetuju. K-06–K-12: rumus seragam, harga termahal per kebun, ~~JM lokasi ke-2 Binanga~~ (diganti K-38), data blok/harga milik RKAP, RKH di AppSheet, impor Excel, templat untuk bagian yang belum ada. K-13: aturan pagu PDO kumulatif (peringatan / blokir). K-14: JM unit anggaran terpisah; entitas kebun milik PDO (pengelompokan diganti K-38). K-15: persetujuan direktur paralel. K-16: versi dokumen hanya naik atas instruksi pemilik produk. K-17: tanam ulang = proyek berpindah lokasi (SS-RPL 2026 di Sosa, berikutnya JM). K-18: harga TBS satu angka setahun per kebun. K-19: realisasi pendapatan & produksi terjual dari Mekari, produksi lapangan dari Aplikasi Panen. K-20: pengambilan data lewat MCP. K-21: MCP di AWS satu server. K-22: blok, hari libur, tarif upah milik Aplikasi Panen; target produksi milik RKAP. K-23: pendapatan dua versi (SP Panen & transfer Mekari). K-24: WBD tanam ulang dari PMO sebagai templat, diimpor kembali oleh PMO. K-25: Head Office hanya dikendalikan dari sisi biaya (tanpa pendapatan & selisih pendapatan − biaya). K-26: templat gaji staf & biaya umum kebun (nominal per bulan, 15 kelompok). K-27: templat berlaku untuk semua kebun; PRD ditetapkan v1.0. K-28–K-32: keputusan review kepatuhan kode 2026-12-02. K-33: pendapatan Mekari per unit lewat akun pendapatan unit, BN dan JM terpisah (IS-11 ditutup). K-34: BN dan JM terpisah secara anggaran pendapatan, biaya, dan realisasi; filter per unit di laporan (akses staf semua unit, endpoint & galat tambahan disahkan, dasbor/fasing WBD/penolakan, impor, data dasar, periode realisasi, MCP tanpa server baru). K-35: unit usaha ternak terpisah. K-36: unit PDO `KP-Ternak`. K-37: KPI potongan sortasi & harga bersih. **K-39: Manajer Keuangan dapat memindahkan sub-kategori PDO sebuah baris anggaran pada versi Berlaku tanpa revisi, tanpa mengubah nilai anggaran.** **K-38: kebun = lokasi fisik yang memiliki anggaran sendiri** — Kota Pinang {KP, KP-Ternak}, Binanga {BN}, Janji Matogu {JM}, Sosa {SS, SS-RPL}, Head Office {HO}; menutup X-04, mengganti K-08 (BN dan JM boleh berbeda harga TBS dan harga satuan) |

## Riwayat

| Tanggal | Perubahan |
| :--- | :--- |
| 2026-12-06 | **K-39 — Manajer Keuangan dapat menyambungkan sub-kategori PDO ke anggaran pada versi *Berlaku*** tanpa revisi: layar baru *Pemetaan Sub-kategori PDO* (FR-PDO-06), dengan nilai anggaran dijaga tetap (BR-PGU-05) dan biaya yang memang tidak dianggarkan tetap lewat revisi RKAP. Melengkapi pilihan **blokir** untuk FR-PDO-05. Catatan keputusan, PRD (FR-PDO-06, BR-PGU-05, NFR-11), SRS RKAP (API-33..35, SRS-38, CALC-11, ERR-PMT-01..03), dan mockup disunting di tempat (versi tidak naik, K-16). |
| 2026-12-06 | `plantation_units.estate_id` ditetapkan **wajib** (NOT NULL): setiap unit berada di satu lokasi fisik, sehingga tidak ada unit yang luput dari laporan per kebun. SRS Penyempurnaan PDO PDO-KBN-01 disunting di tempat. |
| 2026-12-06 | **K-38 — kebun = lokasi fisik yang memiliki anggaran sendiri** (kesamaan pengelola tidak membentuk kebun). Janji Matogu menjadi kebun tersendiri, `KP-Ternak` unit ternak di dalam Kebun Kota Pinang, dan BN/JM boleh berbeda harga TBS maupun harga satuan. Menutup `issues/Isu_Uji_Penerimaan_List_Estates_BN_JM.md` (X-04) dan IS-PDO-01, mengganti K-08 serta bagian pengelompokan K-14/K-34. Catatan keputusan, PRD v1.0 (§5, FR-LAP-07/08, §10), SRS RKAP v1.0 (SRS-30), SRS Penyempurnaan PDO v1.0 (§3 PDO-KBN-01..03, uji 8.2, §9, IS-PDO-01), SRS Tool MCP PDO v1.0 (PDO-MCP-01, §5), dan mockup disunting di tempat (versi tidak naik, K-16). |
| 2026-12-04 | `planning/Sprint1_Backlog_RKAP.md` dan `planning/Sprint1_Planning_RKAP.md`: seluruh revisi 2026-12-04 dijadikan Sprint 1 (14 story, 63 poin; periode 7–18 Des 2026) untuk dikerjakan Claude Code. Dokumen berlaku tidak berubah. |
| 2026-12-04 | Serapan vs PDO: angka **yang ditransfer** (HO ke kebun) ditambahkan di antara pengajuan dan realisasi. PRD FR-PDO-02/FR-LAP-02, SRS RKAP SRS-31/API-61/MCP-04, SRS Penyempurnaan PDO PDO-API-04/05, SRS Tool MCP PDO PDO-MCP-03 (field `ditransfer`), dan mockup disunting di tempat. |
| 2026-12-04 | NFR-12: menu vertikal dapat disembunyikan/ditampilkan (tombol ☰ di bilah atas, Ctrl/⌘ + B). PRD, SRS-04, mockup disunting di tempat. |
| 2026-12-04 | Menu utama: **Overview** (Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Anggaran & Realisasi) dan **Penyusunan** (Draft RKAP, Produksi & Pendapatan, Impor Excel, Persetujuan) — PRD NFR-11 baru, SRS-04. Mode Presentasi untuk tabel Ringkasan per bulan (FR-LAP-07, SRS-30). PRD, SRS, mockup disunting di tempat. |
| 2026-12-04 | Anggaran Tahunan — tabel Anggaran per pos: rincian dikelompokkan per item biaya (unit di bawah item); mode Presentasi layar penuh dengan unit sebagai kolom (Rp, Rp/ha TM, Rp/kg TBS per unit; unit belum diisi tampil kosong). PRD FR-LAP-08, SRS-37, mockup disunting di tempat. |
| 2026-12-04 | Anggaran Tahunan: menu dipindah ke bawah Dasbor; ekspor Excel per lembar (Konsolidasi, Kebun Binanga, per unit); pos CAPEX per jenis unit (HO & Ternak hanya C4). PRD FR-LAP-08, SRS-37, mockup disunting di tempat. |
| 2026-12-04 | K-37: KPI potongan sortasi & harga bersih (IS-16 ditutup). PRD, SRS RKAP, SRS Tool MCP Panen (PNN-T-04 field tambahan), dan mockup disunting di tempat. |
| 2026-12-04 | K-36: unit ternak `KP-Ternak` (IS-15 ditutup); semua realisasi pendapatan dan beban bunga dari Mekari (IS-17 ditutup). PRD, SRS RKAP, dan mockup disunting di tempat. |
| 2026-12-04 | K-35 struktur pos anggaran OPEX/CAPEX: PRD v1.0 disunting di tempat (BR-HIT-06/07, BR-STR-01/02, BR-TRK-01, FR-RKP-15/16, FR-LAP-08 halaman Anggaran Tahunan, unit Ternak); mockup v0.1 (layar `#/anggaran`, dasbor & daftar RKAP OPEX/CAPEX, arus kas OPEX/CAPEX, unit Ternak) dan SRS RKAP v1.0 (ENT-35, SRS-09/09a, CALC-04/10, API-70/71, SRS-36) disunting di tempat. |
| 2026-12-03 | SRS Penyempurnaan PDO v1.0 disunting di tempat menjawab permintaan `barumun-pdo/docs/API-SPEC-Integrasi-RKAP-v0.1.md`: endpoint `/integration/*` baru (memakai ulang logika lama), kontrak bersama PDO-API-U-01/02, respons berbentuk objek, definisi `final` & status di PDO-API-05, rincian `INTEGRASI_RKAP` + PDO-ROL-03. |
| 2026-12-03 | PR #2 (KD-01..KD-16) di-merge ke main. PR `mcp-panen` & `mcp-pmo` di-merge; CI/CD dipasang di 3 repo MCP. Memo lanjutan setup SSH & rilis untuk Claude Code: `guides/Memo_Claude_Code_Setup_CICD_MCP_2026-12-03.md`. Dokumen berlaku tidak berubah. |
| 2026-12-02 | SRS Tool MCP PDO, Panen, PMO v1.0 terbit (tool tambahan di server MCP yang sudah berjalan). SRS RKAP (SRS-21, Lampiran B) dan SRS Penyempurnaan PDO (§5) merujuk ke SRS tool. README: jenis SRS ditambah. |
| 2026-12-02 | K-34: PRD (§5 Unit, FR-LAP-07), SRS (API-63, SRS-30), mockup (filter per unit di Anggaran & Realisasi) disunting di tempat. |
| 2026-12-02 | K-33: IS-11 ditutup — PRD (IS-11, §10) dan SRS RKAP (ENT-32, MCP-13) disunting di tempat. |
| 2026-12-02 | Keputusan K-28–K-32 dari `issues/Review_Kepatuhan_Kode_2026-12-02.md`. PRD v1.0, SRS RKAP v1.0, SRS Penyempurnaan PDO v1.0, dan mockup v0.1 disunting di tempat (versi tidak naik, K-16). |
| 2026-11-27 | Repo `gunandasrg-halotec/barumun-rkap`: struktur kode (`apps/api`, `apps/web`, `apps/mcp`, `infra/docker`, CI) dan panduan agen `guides/Prompt_Codex_Pengembangan_RKAP.md` + `AGENTS.md`. Dokumen berlaku tidak berubah. |
| 2026-11-27 | **Baseline v1.0** atas instruksi pemilik produk (K-27): PRD v0.2 → `archive/product/`, PRD v1.0 terbit; SRS RKAP v1.0 dan SRS Penyempurnaan PDO v1.0 terbit pertama. Permintaan perubahan Aplikasi Panen & PMO ada di Lampiran B SRS RKAP. Mockup v0.1 tetap, kini mengacu PRD v1.0. |
| 2026-11-27 | K-24: WBD tanam ulang — struktur awal dari PMO (Tanam Ulang Sosa 2026, 93 item), dapat ditambah/dihapus, diimpor PMO dari RKAP setelah disahkan. PRD v0.2 (FR-RKP-10, FR-RKP-14, §10, IS-12) & mockup v0.1 (layar Proyek Tanam Ulang) disunting di tempat. |
| 2026-11-27 | K-21 MCP di AWS satu server dengan RKAP; K-22 blok/hari libur/tarif upah milik Aplikasi Panen, target produksi milik RKAP (IS-13 & IS-07 ditutup); K-23 dua versi realisasi pendapatan (SP Panen vs transfer Mekari, BR-PND-02). PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | K-20: pengambilan data lewat MCP (PDO, Panen, Mekari; RKAP menyediakan `barumun-rkap`). PRD v0.2 §10 ditulis ulang per tool MCP, NFR-10, IS-13 (tumpang tindih data dasar dengan Aplikasi Panen). Aturan ditambahkan ke CLAUDE.md. |
| 2026-11-27 | K-26: templat RKAP Biaya Umum diterima dan disimpan di `data/`. PRD v0.2: FR-RKP-11, BR-HIT-08 baru, BR-FAS-01 (e), FR-IMP-01, IS-08, IS-14 baru (sub-kategori PDO yang belum ada), Lampiran A. Mockup v0.1: layar baru Gaji & Biaya Umum (`#/umum/KP`), pohon anggaran & daftar templat impor diperbarui. Disunting di tempat. |
| 2026-11-27 | K-25 / BR-HO-01: Head Office hanya biaya. Anggaran & Realisasi filter HO: kartu biaya, selisih biaya, sisa anggaran; tabel hanya bagian biaya. Layar RKAP: kolom pendapatan, Rp/kg, HPP, Profit/Loss kosong untuk HO. Produksi & Pendapatan: HO dan proyek tidak ada di pilihan unit. PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | FR-LAP-07: kartu Surplus/Minus (posisi cash) kini memuat anggaran, capaian %, bilah capaian, selisih, dan status sesuai/di bawah anggaran. PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | Dasbor: kartu diurutkan Produksi, Pendapatan, Biaya, HPP, Profit/Loss; HPP kini gabungan KP+BN+JM (sebelumnya hanya KP). Layar RKAP 2027: kolom ton/ha, Rp/kg, HPP, Profit/Loss + baris total. BR-HIT-07 (Profit/Loss) ditambahkan; BR-HIT-06, FR-RKP-01, FR-LAP-01 diperbarui. PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | FR-RKP-01: layar RKAP 2027 menambah kolom Pendapatan (produksi kg × harga TBS kebun) setelah kolom Produksi. PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | FR-LAP-07 tata letak: ringkasan per bulan dalam format arus kas — Pendapatan (produksi, SP, Mekari, selisih), Biaya per pusat biaya, Posisi cash bulan berjalan & kumulatif; bulan sebagai kolom berisi Anggaran/Realisasi/Selisih + total s.d. & anggaran setahun. Matriks pusat biaya terpisah dilebur ke tabel ini. PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | FR-LAP-07 diperluas: anggaran & realisasi per bulan (produksi, pendapatan, biaya, surplus). K-19 sumber realisasi: Mekari Jurnal (pendapatan & produksi terjual), Aplikasi Panen (produksi lapangan), PDO (biaya). IS-11 (pemetaan Mekari per unit), IS-12 (biaya di luar PDO). PRD v0.2 & mockup v0.1 disunting di tempat. |
| 2026-11-27 | FR-LAP-07 laporan biaya per bulan (filter Kebun & HO) ditambahkan di PRD v0.2 dan layar "Biaya per Bulan" di mockup v0.1 (disunting di tempat). |
| 2026-11-27 | K-18: harga TBS satu angka setahun per kebun — PRD v0.2 (BR-PND-01, FR-DAT-09) dan mockup v0.1 disunting di tempat. |
| 2026-11-27 | Mockup v0.1 (13 layar + drawer rincian Level 2) diterbitkan; peta layar ↔ kode PRD ada di layar "Peta Layar ↔ PRD". |
| 2026-11-27 | PRD v0.2 disunting di tempat: proyek tanam ulang berpindah lokasi (K-17, IS-10). |
| 2026-11-27 | PRD v0.2 disunting di tempat: IS-02 ditutup (K-15, persetujuan paralel). Aturan K-16: versi hanya naik atas instruksi pemilik produk. |
| 2026-11-27 | PRD v0.2: IS-01 dan IS-06 ditutup (K-13, K-14). v0.1 dipindah ke `archive/product/`. |
| 2026-11-26 | PRD v0.1 (draf) diterbitkan; keputusan K-06–K-12 ditambahkan. |
| 2026-11-26 | Keputusan arah produk K-01–K-05 dicatat; `specs/` memuat dua SRS (RKAP + Penyempurnaan PDO); analisis Excel RKAP kebun 2027 dan konteks PDO ditambahkan di `handover/`. |
| 2026-11-26 | Struktur folder `DOCS/` dibuat mengikuti standar `SAH_Docs`. |
