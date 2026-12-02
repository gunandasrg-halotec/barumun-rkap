# Review Kepatuhan Kode terhadap PRD v1.0 & SRS v1.0

**Untuk**: Pemilik produk / arsitek · **Dari**: Review Claude
**Tanggal**: 2026-12-02
**Kode yang diperiksa**: `main` @ `f2aa94d` (hasil Codex Fase 0–7)
**Metode**: membaca kode, tanpa menjalankan test
**Prinsip**: PRD dan SRS menjadi acuan. Kode yang tidak sejalan diubah. Dokumen hanya diubah atas keputusan di daftar B.
**Status**: Daftar B diputuskan 2026-12-02 → K-28–K-32. PRD/SRS/SRS PDO/mockup v1.0 sudah disunting di tempat. Yang tersisa hanya pekerjaan kode di daftar A + C.

---

## A. Perubahan kode yang wajib dilakukan (tidak sejalan dengan PRD/SRS)

| Kode | Temuan | Acuan | Yang harus dilakukan |
| :--- | :--- | :--- | :--- |
| KD-01 | Realisasi produksi dan pendapatan SP dari Aplikasi Panen tidak diambil. `RealisasiRkap::panen()` hanya membaca tabel `realisasi_snapshot`, padahal tidak ada proses yang mengisinya. Akibatnya kolom realisasi produksi/SP di Anggaran & Realisasi selalu kosong. | SRS-21 MCP-08/09 (status **ada**), SRS-30, API-62, FR-LAP-03 | Panggil `barumun-panen.get_production_summary` / `get_production_trend` / `get_production_vs_target` dan `get_harga_tbs_trend`, tambahkan ke daftar izin `McpClient`, isi ENT-30 lewat JOB-06, dan buat uji kontrak skema (SRS-50). |
| KD-02 | Realisasi biaya tanam ulang dari PMO tidak diambil. Kode langsung menandai PMO "tidak tersedia". | SRS-21 MCP-11 (status **ada**), SRS-30 (`rpl_sumber_realisasi = pmo`) | Panggil `barumun-pmo.budget_vs_realization` / `project_dashboard` untuk unit proyek, lalu simpan ke ENT-30 (`biaya_pmo`). |
| KD-03 | Kolom realisasi RKB dari Panen belum ada. | FR-RKP-07, SRS-21 MCP-12 | Panggil `barumun-panen.get_pemeliharaan_vs_rencana` dan tampilkan realisasi di layar RKB/fasing. |
| KD-04 | Tabel `pengaturan` (ENT-33) belum ada. Ambang kewajaran ditulis tetap 20% di `ValidasiRkap`, dan sumber realisasi RPL dibaca dari `.env`. | ENT-33, SRS-34, SRS-30 | Buat ENT-33 dengan kunci `kewajaran_ambang_persen` (default 20) dan `rpl_sumber_realisasi` (default `pmo`). Hanya ADMIN/MANAJER_KEUANGAN yang boleh mengubah, dan setiap perubahan diaudit. |
| KD-05 | Tabel `mekari_pemetaan` (ENT-32) belum ada; pendapatan Mekari belum diambil. | ENT-32, MCP-13, K-33 | Buat ENT-32 (unit ↔ akun pendapatan, pilih akun dari `accounts_list`; BN dan JM terpisah) dan layar pemetaannya; ambil mutasi akun per bulan lewat `general_ledger` (MCP-13) untuk baris "Pendapatan — Mekari" per unit, dijumlah ke kebun dan konsolidasi. |
| KD-06 | Pilihan tahun anggaran di header ditulis langsung di kode (2027 dan 2026). | FR-RKP-01, API-20, ENT-01 | Ambil daftar tahun dari `tahun_anggaran` (endpoint daftar tahun, lihat KP-01). |

---

## B. Isu terbuka yang harus diputuskan (arsitek & pemilik produk)

Setiap keputusan nantinya dituangkan ke PRD/SRS/mockup v1.0 (sunting di tempat, K-16), baru kemudian dikerjakan di kode.

| Kode | Pertanyaan | Kondisi kode sekarang | Usulan |
| :--- | :--- | :--- | :--- |
| KP-01 | Endpoint tambahan di luar SRS: `GET /versi` (pemilih versi), `GET` daftar batch impor, `DELETE` batal batch, `GET` unduh berkas sumber, `GET /ekspor/{id}` dan `/ekspor/{id}/unduh`, `POST /laporan/realisasi/buka-ulang`, `GET /internal/versi` (RKT-04). Disahkan atau dihapus? | Sudah dibuat, masing-masing disertai isu | **Sahkan** dan tambahkan ke SRS §5. Semuanya dibutuhkan oleh FR-IMP-07, FR-LAP-04, BR-PND-02, dan mockup. Tambahkan juga `GET /tahun` untuk KD-06. |
| KP-02 | Kode galat HTTP umum (404, validasi format, 500) belum ada di SRS. | Memakai `ERR-HTTP-<status>` | **Sahkan** dan tambahkan ke SRS §12. |
| KP-03 | Cakupan baca STAFF_KEUANGAN dan STAFF_PURCHASING: PRD §4 menyebut "sesuai cakupan unit PDO", sedangkan SRS-06 menyebut "semua unit". | Mengikuti PRD (dibatasi unit) | Putuskan salah satu, lalu samakan PRD dan SRS. |
| KP-04 | Penyegaran peran per jam (JOB-03) tidak bisa berjalan tanpa menyimpan token PDO. | Sesi otomatis ditutup setelah 60 menit, pengguna login ulang | Tambahkan `PDO-API-08 GET /integration/users/{id}/access` (akun `INTEGRASI_RKAP`) ke SRS PDO. Sampai tersedia, login ulang 60 menit diterima. |
| KP-05 | Dasbor: SRS memakai versi **Berlaku**, sedangkan mockup menampilkan **Draf** beserta status penyusunan. | Versi Berlaku; tahun tanpa versi Berlaku tampil kosong | Tampilkan Berlaku. Bila belum ada, tampilkan Draf terakhir berlabel "Draf — belum disahkan" khusus untuk penyusun dan penyetuju. Mockup & SRS disesuaikan. |
| KP-06 | Fasing anggaran WBD tanam ulang: item punya tanggal mulai–selesai, tetapi SRS tidak mengatur sebarannya ke bulan. | Seluruh nilai diletakkan di bulan mulai (pohon dan pagu) | Sebar **rata dari bulan mulai sampai bulan selesai**. Item tanpa tanggal masuk bulan pertama proyek. |
| KP-07 | Impor data non-biaya (areal, produksi, RKB): ke mana disimpan, dan apakah boleh menimpa data yang sudah ada? | Tidak disimpan; hanya baris biaya | Areal: tidak disimpan (luas/pokok milik Panen, fase disalin manual). Produksi: histori → ENT-19; rencana menimpa draf dengan konfirmasi. RKB: menimpa per kegiatan × blok dengan konfirmasi. |
| KP-08 | Aturan impor Excel lama: ambang anomali harga, fasing untuk berkas tanpa fasing, penyeragaman harga termahal, dan pemetaan sub-kategori PDO yang tidak jelas. | Ambang 20%; fasing rata; harga diseragamkan hanya pada versi draf/dikembalikan; pemetaan dipilih penyusun | Setujui perlakuan sementara ini sebagai aturan tetap SRS-29. |
| KP-09 | Uji acuan SRS-12: CSV ekstrak tidak memuat konversi dan faktor alokasi. Ada 14 baris yang totalnya beda dengan hasil hitung kebutuhan × tarif × rotasi. | Diuji dari checkpoint kebutuhan (522 baris) | Terima pendekatan ini. Mintakan tim Barumun mengonfirmasi 14 baris tersebut (masuk ke review anomali Excel). |
| KP-10 | Data dasar dari Panen: luas/pokok sebagai snapshot, kolom ancak, kenaikan fase, dan siapa pengelola master kegiatan/bahan/satuan. | Snapshot ENT-15; ancak tidak ditampilkan; fase disalin manual; master dikelola ADMIN | Setujui. Hapus kolom ancak dan saran kenaikan fase otomatis dari mockup. SRS-06: ADMIN mengelola kegiatan, bahan, dan satuan. |
| KP-11 | Penolakan RKAP: PRD menyebut kembali ke **Draf**, sedangkan SRS-25 memakai status **Dikembalikan**. Bagaimana pula membandingkan versi lintas tahun? | Mengikuti SRS (Dikembalikan, dapat diedit) | Samakan PRD dengan SRS. Banding lintas tahun dicocokkan per kegiatan/bahan; baris yang tidak punya pasangan tampil sebagai tambah/hapus. |
| KP-12 | Periode realisasi: siapa yang boleh menutup kembali periode yang sudah dibuka ulang, dan di mana biaya PDO yang sub-kategorinya dipakai beberapa pusat biaya ditampilkan? | Buka ulang oleh MANAJER_KEUANGAN; biaya tanpa pusat yang pasti masuk baris "belum terpetakan" | Setujui, ditambah tombol "Tutup periode" untuk MANAJER_KEUANGAN (diaudit). Scheduler tidak menutup otomatis periode yang dibuka manual. |
| KP-13 | Mockup tertinggal dari kode dan keputusan terbaru: menu Peta Layar & kode PRD sudah dihapus dari aplikasi atas permintaan pengguna, fungsi contoh fasing `spread` berbeda dari CALC-05, dan masih ada rujukan PRD v0.2. | — | Perbarui mockup v0.1 di tempat setelah KP-05/06/10 diputuskan. |
| KP-14 | IS-11 (pemetaan Mekari per unit) dan IS-12 (sumber realisasi tanam ulang). | Mekari belum dipetakan; RPL default `pmo` | Putuskan IS-11 beserta daftar tag/akun Mekari per unit. Untuk IS-12, sahkan opsi `pmo`. |
| KP-15 | Kontrak tool MCP baru dari tim lain: bentuk respons `list_units` (MCP-01), tool Panen B-1..3, PMO `get_wbd`, dan endpoint integrasi PDO. | Memakai fake berbasis fixture | Tetapkan tenggat kepada tim PDO, Panen, dan PMO. Uji kontrak di staging (SRS-50) sebelum rilis. |

### Keputusan (2026-12-02)

| Kode | Keputusan | Dicatat di |
| :--- | :--- | :--- |
| KP-01, KP-02 | Disahkan (API-07, API-32, API-45..47, API-66..69, `/internal/versi`; `ERR-HTTP-<status>`) | K-28; SRS §5, §12, SRS-22 |
| KP-03 | STAFF_KEUANGAN & STAFF_PURCHASING melihat **semua unit** | K-28; PRD §4, SRS-06 |
| KP-04..KP-13 | Usulan dijalankan | K-28–K-32 |
| KP-14 | IS-12 → PMO (ditutup). IS-11 ditutup: tiap unit kebun punya akun pendapatan sendiri di Mekari, BN dan JM terpisah (K-33) | K-29, K-33; PRD §12 |
| KP-15 | Server MCP sudah berjalan; yang dibutuhkan hanya **tool tambahan** di server yang ada | K-32; PRD §10, SRS-21, SRS PDO §5 |

**IS-11 (ditutup 2026-12-02, K-33 — setiap unit kebun (BN dan JM terpisah) punya akun pendapatan sendiri; pilihan (a) dengan penanda = akun).** Latar: Yang dibutuhkan bukan akun Mekari per unit. Mekari tetap satu sistem keuangan. Pertanyaannya: di
dalam Mekari yang satu itu, bagaimana penerimaan transfer TBS dari pabrik bisa dikenali berasal dari kebun mana
(KP, Binanga/JM, Sosa), supaya laporan Anggaran & Realisasi per kebun bisa membandingkan versi SP dan versi transfer.
Pilihan: (a) faktur/penerimaan di Mekari sudah diberi penanda kebun (tag, produk "TBS <kebun>", atau pelanggan per
PKS/kebun) → RKAP memetakan penanda itu; (b) belum ada penanda → mulai 2027 tim keuangan menambahkan tag kebun pada
setiap transaksi penjualan TBS; (c) tidak dipisah → pendapatan versi transfer hanya ditampilkan pada filter
**Semua** (konsolidasi), sedangkan per kebun hanya versi SP.

## C. Perubahan kode tambahan akibat keputusan daftar B

| Kode | Perubahan | Acuan |
| :--- | :--- | :--- |
| KD-07 | STAFF_KEUANGAN & STAFF_PURCHASING membaca semua unit (hapus pembatasan cakupan unit untuk dua peran ini) | SRS-06, K-28 |
| KD-08 | Penyegaran akses lewat `PDO-API-08` saat endpoint tersedia (pertahankan login ulang 60 menit sebagai cadangan) | SRS-05 langkah 4 |
| KD-09 | Dasbor: bila belum ada versi Berlaku, tampilkan Draf terakhir berlabel untuk penyusun & penyetuju; peran lain `versi = null` | API-60, FR-LAP-01 |
| KD-10 | Fasing `wbd` (f): rata dari bulan rencana mulai s.d. selesai, dipakai di pohon anggaran dan pagu | CALC-05 (f), CALC-08 |
| KD-11 | Banding versi lintas tahun: cocokkan per (pusat biaya, kegiatan/bahan, uraian); sisa → tambah/hapus | CALC-09 |
| KD-12 | Impor non-biaya: simpan histori produksi (ENT-19); rencana produksi & RKB menimpa Draf setelah konfirmasi, satu transaksi dengan simpan biaya; areal tidak disimpan | SRS-29a, FR-IMP-08 |
| KD-13 | API-69 tutup periode; kolom `dibuka_manual`; JOB-06 tidak menutup periode yang dibuka manual | SRS-30, BR-PND-02 |
| KD-14 | Ambang anomali harga impor dibaca dari `pengaturan.kewajaran_ambang_persen` (bersama KD-04) | SRS-29a |
| KD-15 | Endpoint tambahan dan `ERR-HTTP-*` beri komentar kode SRS baru (API-07/32/45..47/66..69) | NFR-09 |
| KD-16 | Laporan arus kas: tambah filter `unit:<kode>` (web: pilihan unit dalam kebun, mis. BN / JM) — semua bagian dan kartu dihitung per unit | API-63, SRS-30, K-34 |
