# Konteks Aplikasi PDO sebagai Dasar Perancangan RKAP

**Tanggal** : 2026-11-26 · **Disusun dari** : kode `barumun-pdo` (bukan dokumen `docs/` PDO) + data produksi via MCP PDO (read-only)
**Status** : Rujukan — bukan dokumen normatif. Yang normatif untuk RKAP adalah PRD/Mockup/SRS di `CURRENT.md`.

> Dokumen desain PDO di `barumun-pdo/docs/` (PRD v1.7, BRD v1.1, ERD v1.2, API Spec v1.0, UI Spec v1.1)
> **sudah tidak selaras** dengan kode. Ringkasan ini diturunkan dari kode dan data aktual.

## 1. Gambaran aplikasi PDO

PDO (Permintaan Dana Operasional) dipakai unit kebun PT Barumun Palma Nauli (company `BPN`) untuk
mengajukan dana operasional bulanan, menerima transfer dari HO, dan mencatat realisasi penggunaannya.

- **Stack:** Laravel 13 (PHP 8.4), React 19 + Vite + TypeScript + Tailwind, PostgreSQL 15, Redis, S3,
  Sanctum, GitHub Actions → AWS. Monorepo `apps/api`, `apps/web`, `apps/mcp` (MCP read-only).
- **Pola kode:** Controller tipis → Service (logika bisnis) → Model; Form Request untuk validasi;
  `AuditLog::append()`; respons standar `{success, data, message}` / `{success:false, error:{code,message}}`.
- **Keamanan baris:** middleware `EnsureUnitAccess` + Global Scope `unit_access` (role unit hanya melihat
  unitnya sendiri + unit yang di-link, mis. SS ↔ SS-RPL).
- **Tema UI:** hijau perkebunan (`green #0f6b45`, `sidebar #0c3d2c`, `bg #f5f7f3`), font Inter, kartu radius 18px.

## 2. Unit kebun (data produksi)

| Kode | Nama | Catatan |
| :--- | :--- | :--- |
| KP | Kota Pinang | unit terbesar (± Rp 400–500 jt/bulan) |
| SS | Sosa | |
| SS-RPL | Sosa - Replanting | unit tertaut (`linked_unit_id`) ke SS |
| BN | Binanga | |
| JM | Janji Matogu | |
| HO | Head Office | ada sebagai unit, belum ada PDO |

## 3. Peran (role)

`ADMIN`, `KERANI` (pembuat PDO, terikat unit), `ASISTEN_KEBUN` (terikat unit), `MANAJER_KEBUN`,
`MANAJER_KEUANGAN`, `STAFF_KEUANGAN`, `DIREKTUR_KEUANGAN`, `STAFF_PURCHASING` (lintas unit).

## 4. Master data biaya (dipakai bersama — kandidat kunci integrasi RKAP)

Hierarki 3 level: `expense_categories` → `expense_subcategories` → `expense_items`.
Produksi: **12 kategori, ± 366 item**. Kategori aktual:

| Kode | Kategori | Porsi Okt-2026 |
| :--- | :--- | ---: |
| BKR | KARYAWAN | 4,8% |
| BPN | PANEN | 15,7% |
| BPL | PEMELIHARAAN/BHL | 10,5% |
| BTR | TRAKSI | 6,2% |
| BTK | TERNAK | 0,6% |
| PBB | PEMBELIAN BAHAN/BARANG | 18,5% |
| BBM | PEMBELIAN BAHAN BAKAR MINYAK | 2,8% |
| UJV | UANG JALAN, KAWAL, VOUCHER, INSENTIF, & KONSUMSI MUAT | 2,2% |
| PHD | PEMBAYARAN HUTANG DAGANG | 17,9% |
| BUL | BIAYA UMUM | 2,6% |
| TUK | TANAM ULANG KELAPA SAWIT | 12,3% |
| LLN | BIAYA LAIN - LAIN | 5,9% |

Atribut item yang relevan: `is_routine` + `routine_plantation_unit_ids` (template PDO per unit),
`mode_input` (`manual` / `auto_external` — tarik dari aplikasi Payroll), `is_deduction` (potongan panjar),
`is_fund_return`, `is_system`, `split_transfer`.

**Temuan kualitas master data (penting untuk RKAP):**
- `default_account_number`, `default_unit`, `default_rate` praktis **kosong** → PDO hanya berbasis **nominal Rupiah**, tanpa volume/satuan/tarif dan tanpa nomor akun (COA).
- Kategori dimensi campur aduk: sebagian kategori = **jenis biaya** (PBB, BBM, UJV), sebagian = **aktivitas/kegiatan** (PANEN, TUK), sehingga "Pupuk TM" bisa ada di PBB maupun BPL; "TRAKSI" muncul sebagai kategori dan juga sub-kategori di BBM, PBB, TUK.
- Kode tidak konsisten dengan induknya (mis. `BUL-CSR-001` di kategori LLN, `PBB-PNN-014` di kategori PANEN), ada duplikasi nama (mis. "PERALATAN KANTOR" ×2, "PANCANG TANAM" ×2) dan salah ketik ("PEMLIHARAAN", "BANGUNAAN").
- PHD (Pembayaran Hutang Dagang) bukan beban periode berjalan — perlu perlakuan khusus di RKAP.

## 5. Siklus PDO (dari kode)

1. **Buat PDO bulanan** — satu per unit per bulan (`BR-PDO-001`), nomor `PDO-YYYY-MM-<UNIT>-NNN`, baris diisi otomatis dari item rutin (`BR-PDO-002`) atau disalin dari PDO lama; item `auto_external` menarik nominal dari Payroll.
2. **Approval** — `draft → submitted (KERANI) → reviewed_asisten (ASISTEN_KEBUN) → in_review_manager (MANAJER_KEBUN & MANAJER_KEUANGAN paralel, keduanya wajib) → in_review_direktur → final (DIREKTUR_KEUANGAN)`. Reject di tahap mana pun → kembali `draft`; self-approval dilarang. Notifikasi WhatsApp.
3. **Transfer** (status final) — keuangan membuat rencana transfer per baris ke tiga "kantong": `rek_kebun`, `pribadi`, `vendor`; draft → commit; total transfer ≤ nominal baris (`BR-TRANSFER-002`). Potongan panjar = transfer negatif.
4. **Realisasi** — sumber dana `kas_kebun` / `rekening_kebun` / `rekening_utama`; plafon per kantong (`BR-REAL-002`), KERANI hanya kantong kebun, STAFF_PURCHASING kantong pribadi/vendor (`BR-REAL-005`); bukti lampiran S3; voucher kas kecil bertanda tangan; realisasi otomatis untuk kantong pribadi/vendor saat ditandai sudah ditransfer.
5. **Tutup PDO** — otomatis awal bulan berikutnya atau manual oleh MANAJER_KEUANGAN (`BR-CLOSE-*`). Saldo kas kebun dibawa sebagai saldo awal.
6. **PDO Tambahan** — hanya jika PDO induk final, satu aktif per unit; approval sama; setelah final di-*merge* ke PDO bulanan. Opsi dana `ho_transfer` atau `kas_kebun`.
7. **Laporan** — Dashboard, serapan per kategori, Buku Kas Kebun, Rekap, Over Budget (saat ini = realisasi > transfer, **bukan** terhadap anggaran tahunan), Bukti Belum Lengkap, ekspor jurnal.

**Belum ada konsep anggaran tahunan sama sekali** di kode PDO (tidak ada tabel/endpoint budget/RKAP).
"Over budget" di PDO hanya membandingkan realisasi terhadap transfer.

## 6. Titik integrasi RKAP ↔ PDO (bahan PRD)

- **Kunci bersama:** `plantation_unit_id` × `expense_item_id` (atau level kategori/sub-kategori) × periode bulan/tahun. `pdo_details.expense_item_id` sudah ada → pemakaian anggaran dapat dihitung dari pengajuan (komitmen) dan realisasi PDO.
- **Kontrol saat pengajuan:** baris PDO / PDO Tambahan dicek terhadap sisa anggaran RKAP (keras = blokir, atau lunak = peringatan + justifikasi di approval).
- **Pemilik master data:** master biaya kini dikelola di PDO. RKAP butuh satu sumber master yang sama (pilihan: RKAP menjadi pemilik, PDO membaca; atau tetap di PDO dan RKAP membaca).
- **Data tambahan dari ekosistem:** aplikasi Payroll (komponen upah), dan aplikasi `barumun-pmo` (proyek, alat berat, BBM — sudah punya `budget_vs_realization`) perlu dipetakan agar tidak tumpang tindih.

## 7. Pelajaran untuk RKAP

Dokumen PDO tertinggal dari kode karena perubahan langsung di kode tanpa revisi dokumen (contoh: kantong
transfer, potongan panjar, voucher kas kecil, kendaraan, saldo awal, PDO Tambahan dana kas kebun — semua
muncul di migrasi Juli–Oktober 2026 tanpa revisi PRD/SRS). Untuk RKAP berlaku aturan `DOCS/README.md` §3:
setiap perubahan perilaku dimulai dari `issues/` → revisi PRD/Mockup/SRS → baru kode.
