# PRD — Aplikasi RKAP PT Barumun Palma Nauli

| | |
| :--- | :--- |
| **Versi** | 1.0 (BASELINE — ditetapkan pemilik produk) |
| **Tanggal** | 2026-11-27 |
| **Pemilik dokumen** | Arsitek / BA — PT Halotec Indonesia |
| **Pemilik produk (klien)** | PT Barumun Palma Nauli |
| **Dasar** | `decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` (K-01 s.d. K-32), `handover/Konteks_Aplikasi_PDO_untuk_RKAP_2026-11-26.md`, `handover/Analisis_Excel_RKAP_Kebun_2027_2026-11-26.md` |
| **Dokumen turunan** | Mockup v0.1 (`design/mockup/index.html`), `specs/SRS_Barumun_RKAP_v1.0.md`, `specs/SRS_Penyempurnaan_PDO_v1.0.md` |

> Konvensi kode: `FR-<MODUL>-<nn>` kebutuhan fungsional, `BR-<MODUL>-<nn>` aturan bisnis, `NFR-<nn>` kebutuhan
> non-fungsional, `IS-<nn>` isu terbuka. Kode tidak dinomori ulang di revisi berikutnya.

---

## 1. Latar belakang

PT Barumun Palma Nauli menyusun RKAP (Rencana Kerja dan Anggaran Perusahaan) tahunan per kebun di Excel. Setiap
kebun membuat beberapa workbook (produksi, pemeliharaan TM, panen, angkutan, TBM, bibitan, ternak) dengan
rumus yang disusun sendiri. Analisis atas RKAP 2027 menemukan rumus total yang tidak seragam, salah hitung bahan
semprot, harga bahan yang berbeda di dalam satu kebun, label bahan yang tertukar, dan angka hasil salin-tempel
antar file. Tidak ada satu tempat untuk melihat RKAP konsolidasi, dan tidak ada jejak persetujuan.

Di sisi lain, sejak pertengahan 2026 unit kebun mengajukan dana operasional bulanan lewat aplikasi PDO. PDO
belum mengenal anggaran tahunan: pengajuan bulanan disetujui tanpa pembanding terhadap RKAP, dan laporan
"over budget" di PDO hanya membandingkan realisasi dengan transfer.

Aplikasi RKAP dibangun untuk menyusun, menyetujui, dan mengendalikan anggaran tahunan, lalu menjadi acuan
pengendalian pengajuan dana di PDO.

## 2. Tujuan dan ukuran keberhasilan

| Tujuan | Ukuran keberhasilan |
| :--- | :--- |
| RKAP tersusun dengan perhitungan yang seragam dan dapat ditelusuri | 100% baris anggaran dihitung dengan rumus baku (BR-HIT-01), kecuali gaji staf & biaya umum yang diisi sebagai nominal per bulan per item (BR-HIT-08); setiap nominal dapat dibuka rinciannya |
| Satu versi RKAP yang sah per tahun, dengan jejak persetujuan | RKAP berstatus *Disahkan* oleh Direktur Operasional dan Direktur Keuangan; riwayat persetujuan tersimpan |
| Pengajuan PDO terkendali oleh anggaran | Setiap pengajuan PDO menampilkan sisa anggaran sub-kategori; pelampauan tercatat dan butuh justifikasi |
| Pemantauan serapan anggaran dan produksi | Laporan anggaran vs pengajuan vs realisasi per unit/sub-kategori/bulan tersedia tanpa olah ulang di Excel |
| Migrasi tanpa salah input | RKAP 2027 masuk lewat impor Excel; selisih hasil hitung ulang vs Excel dilaporkan per baris |

## 3. Ruang lingkup

**Termasuk (K-02):**
- Data dasar anggaran: kebun & lokasi, blok dan areal statemen per tahun, kegiatan, bahan, satuan, harga
  satuan per kebun, norma/dosis, kalender hari kerja.
- RKAP produksi TBS dan pendapatan.
- RKAP pendapatan lain-lain (penjualan bibit, limbah batang, sewa alat, dan sejenisnya) per unit (K-35).
- RKAP biaya: pemeliharaan TM, pemeliharaan TBM, bibitan, panen, angkutan, traksi, gaji staf &
  karyawan kebun, biaya umum.
- RKAP investasi: tanam ulang (unit SS-RPL dan kebun lain bila ada) dan investasi non-tanaman (bangunan,
  kendaraan/truk, alat berat, peralatan) (K-35).
- RKAP Head Office, termasuk beban bunga pinjaman dan administrasi bank (K-35).
- RKAP **unit usaha Ternak** — unit tersendiri dengan anggaran pendapatan dan biaya sendiri, seperti di PDO (K-35).
- Penyajian anggaran tahunan dalam **struktur pos anggaran** OPEX/CAPEX (BR-STR-01, FR-LAP-08).
- Rencana Kerja Bulanan (RKB) sebagai dasar pembagian anggaran per bulan.
- Impor Excel, alur persetujuan, revisi RKAP, laporan & dasbor, layanan pagu untuk PDO.

**Tidak termasuk:**
- Rencana Kerja Harian (RKH), laporan panen dan perawatan harian — dikelola aplikasi panen & perawatan
  (AppSheet) (K-10).
- Transaksi pengajuan, transfer, dan realisasi dana — tetap di PDO.
- Akuntansi/jurnal, penggajian (aplikasi Payroll), pengelolaan proyek & alat berat (aplikasi PMO).
- Manajemen pengguna — pengguna dan peran tetap dimiliki PDO (K-01).

## 4. Pengguna dan peran

Pengguna dan peran dikelola di PDO; RKAP membaca daftar peran dari PDO (K-01). Peran **Direktur
Operasional** belum ada di PDO dan diusulkan ditambahkan lewat SRS Penyempurnaan PDO.

| Peran (kode PDO) | Peran di RKAP |
| :--- | :--- |
| `MANAJER_KEBUN` | **Penyusun.** Menyiapkan areal statemen, produksi, kegiatan, RKB, dan biaya teknis kebun; mengunggah impor Excel kebun |
| `MANAJER_KEUANGAN` | **Penyusun.** Menetapkan harga satuan & asumsi (harga TBS, target potongan sortasi), melengkapi biaya umum, HO, investasi; mengonsolidasi dan mengajukan RKAP |
| `DIREKTUR_OPERASIONAL` *(baru)* | **Penyetuju** RKAP |
| `DIREKTUR_KEUANGAN` | **Penyetuju** RKAP |
| `ADMIN` | Mengelola data dasar (kebun-lokasi, master kegiatan, bahan/alat, satuan, templat impor) dan pengaturan (K-31) |
| `ASISTEN_KEBUN`, `KERANI` | Melihat RKAP dan serapan unitnya (hanya baca), sesuai cakupan unit di PDO |
| `STAFF_KEUANGAN`, `STAFF_PURCHASING` | Melihat RKAP dan serapan **semua unit** (hanya baca), tidak dibatasi cakupan unit PDO (K-28) |

## 5. Konsep dan istilah

| Istilah | Arti |
| :--- | :--- |
| **Tahun anggaran** | Periode RKAP (Januari–Desember). Satu tahun anggaran punya satu RKAP sah yang berlaku pada satu waktu. |
| **Kebun** | **Lokasi fisik yang memiliki anggaran sendiri** (K-38). Kesamaan pengelola — satu Asisten Kebun atau Kerani menangani dua lokasi — adalah penugasan orang dan tidak membentuk kebun. Kota Pinang = {KP, KP-Ternak}; Binanga = {BN}; Janji Matogu = {JM}; Sosa = {SS, SS-RPL}; Head Office = {HO}. Unit usaha di dalam satu lokasi (mis. `KP-Ternak`) dan unit proyek tanam ulang (mis. `SS-RPL`, K-17) ikut kebun lokasinya walau anggarannya sendiri. Satu daftar harga satuan (K-07) dan satu harga TBS (K-18) berlaku **per kebun**, sehingga BN dan JM boleh berbeda. Data kebun dimiliki PDO (§10). |
| **Unit/Lokasi** | Unit kebun milik PDO (`plantation_units`). **Anggaran pendapatan, anggaran biaya, realisasi keduanya, dan pengendalian PDO tetap per unit** (K-14, K-34) — juga untuk unit yang sekebun, mis. `KP` dan `KP-Ternak`. BN dan JM adalah unit dari **kebun yang berbeda** (K-38), sehingga keduanya tidak berbagi apa pun dan hanya bertemu di konsolidasi. |
| **Blok** | Petak tanaman dalam unit: kode blok, tahun tanam, luas (ha), jumlah pokok, komposisi pokok. |
| **Areal statemen** | Potret blok per tahun anggaran beserta fase tanaman dan luas non-tanaman. |
| **Fase** | TM (tanaman menghasilkan), TBM I/II/III, Bibitan (PN/MN), Tanam Ulang, non-tanaman. |
| **Pusat biaya** | Pengelompokan anggaran dalam unit, sesuai cara kebun menyusun: Pemeliharaan TM, Pemeliharaan TBM-n, Bibitan, Panen, Angkutan, Traksi, Gaji Staf & Karyawan, Biaya Umum, Investasi/Tanam Ulang, Investasi Non-Tanaman, Pendapatan Lain-lain, Head Office (termasuk Beban Bunga & Bank), dan Ternak (hanya di unit Ternak) (K-35). |
| **Pos anggaran** | Pengelompokan untuk **membaca** anggaran secara manajemen (BR-STR-01): Pendapatan, OPEX (biaya produksi kebun A1–A6, ternak, G&A Head Office), dan CAPEX. Setiap kelompok kegiatan punya satu pos anggaran; kebun tetap mengisi per pusat biaya (K-35). |
| **OPEX / CAPEX** | OPEX = biaya operasional yang masuk laba rugi. CAPEX = belanja modal yang dikapitalisasi (pemeliharaan TBM, bibitan, tanam ulang, investasi non-tanaman) dan **tidak** masuk laba rugi maupun HPP (K-35). |
| **Unit Ternak** | Unit usaha ternak yang terpisah dari unit kebun, dengan anggaran pendapatan dan biaya sendiri dan PDO sendiri (K-35). |
| **Kelompok kegiatan** | Bagian dalam pusat biaya, mis. Pemupukan SM I, Pemeliharaan Jalan & Parit, Alat Panen. |
| **Baris rincian** | Satu baris perhitungan (Level 2 — K-05): uraian, satuan, volume, dosis, konversi, rotasi, tarif → total. |
| **Fasing** | Pembagian total baris ke 12 bulan. |
| **RKB** | Rencana Kerja Bulanan: volume kegiatan per blok per bulan; dasar fasing. |
| **Sub-kategori PDO** | `expense_subcategories` di PDO. Setiap baris rincian dipetakan ke satu sub-kategori PDO — level pengendalian (K-03). |
| **Pagu** | Anggaran sub-kategori PDO per unit per bulan yang dipakai PDO untuk pengecekan. |
| **Proyek tanam ulang** | Pekerjaan replanting pada blok tertentu di satu unit induk, dianggarkan sebagai pusat biaya Investasi/Tanam Ulang. Lokasinya berpindah antar tahun (2026: Sosa; rencana berikutnya: Janji Matogu) (K-17). Di PDO saat ini diwakili unit `SS-RPL`. |
| **Versi RKAP** | RKAP Awal (v0) dan Revisi (R1, R2, …). Hanya satu versi berstatus *Berlaku* per tahun. |

## 6. Aturan perhitungan baku (K-06)

**BR-HIT-01 — Rumus baris rincian.** Semua baris (upah, bahan, alat, jasa, gaji) memakai satu rumus:

```
Kebutuhan per rotasi  = Volume × Dosis ÷ Konversi           (Dosis = 1 dan Konversi = 1 bila tidak relevan)
Kebutuhan setahun     = Kebutuhan per rotasi × Rotasi
Total biaya           = Kebutuhan setahun × Tarif × Faktor alokasi
```
- **Volume** — basis kegiatan dalam satuan basis (pokok, ha, meter, orang, trip, ekor, kg TBS …), boleh diambil
  otomatis dari areal statemen (jumlah pokok / luas fase) atau dari RKAP produksi (kg, tandan).
- **Dosis** — jumlah per satuan basis (kg/pokok, liter/ha, kep/ha, HK/ha …).
- **Konversi** — isi kemasan atau norma (mis. 50 kg/sak, 8 pokok/kep).
- **Rotasi** — frekuensi setahun; 1 bila sekali.
- **Tarif** — harga per satuan kebutuhan, diambil dari daftar harga satuan kebun (BR-HRG-01); boleh ditimpa
  per baris dengan alasan wajib.
- **Faktor alokasi** — porsi biaya bersama untuk pusat biaya ini (mis. gaji mandor dibagi menurut luas fase
  162,87 ÷ 200 ha). Default 1.

**BR-HIT-02 — Upah dan bahan dipisah.** Kegiatan yang memakai bahan dicatat sebagai dua baris: baris upah dan
baris bahan, masing-masing dengan satuan, tarif, dan sub-kategori PDO sendiri. Volume baris bahan default
mengikuti baris upah induknya.

**BR-HIT-03 — Tidak ada nominal tanpa rincian.** Nominal Level 1 selalu hasil penjumlahan baris rincian;
nominal tidak dapat diketik langsung. Untuk pos yang memang lump-sum, dipakai baris dengan volume 1, satuan
"paket", rotasi 1.

**BR-HIT-04 — Pembulatan.** Perhitungan disimpan tanpa pembulatan; tampilan Rupiah dibulatkan ke rupiah
penuh; kebutuhan bahan ditampilkan 2 desimal. Pembulatan ke kemasan utuh menjadi isu terbuka IS-05.

**BR-HIT-05 — Ringkasan per pusat biaya.** Sistem menghitung otomatis Rp/ha (pusat biaya tanaman), Rp/pokok
(bibitan), Rp/ekor (unit Ternak), dan Rp/kg TBS (TM, panen, angkutan).

**BR-HIT-06 — HPP lapangan dan COP kebun (K-35).** Ada dua angka harga pokok per kg TBS:
- **HPP lapangan** Rp/kg = (Pemeliharaan TM + Panen + Angkutan) ÷ kg produksi RKAP unit — definisi lama, dipakai
  untuk membandingkan efisiensi lapangan.
- **COP kebun** (*cost of production*) Rp/kg = jumlah **biaya produksi kebun A1–A6** (BR-STR-01, termasuk gaji staf
  dan biaya umum kebun) ÷ kg produksi RKAP unit. **COP kebun adalah KPI harga pokok utama** di dasbor dan laporan.

Keduanya tidak memuat CAPEX, biaya ternak, maupun G&A Head Office. Angka gabungan (kebun atau seluruh RKAP) = jumlah
biaya ÷ jumlah kg unit yang berproduksi, bukan rata-rata sederhana angka unit.

**BR-HIT-07 — Laba rugi (K-35).** Laba rugi hanya memuat pendapatan dan **OPEX**; **CAPEX tidak masuk laba rugi**
(pemeliharaan TBM, bibitan, tanam ulang, investasi non-tanaman).
- **Unit kebun:** Laba kebun = pendapatan (penjualan TBS + pendapatan lain-lain) − biaya produksi kebun A1–A6.
  Margin = laba kebun ÷ pendapatan.
- **Unit Ternak:** Laba ternak = pendapatan ternak − biaya ternak.
- **Head Office:** hanya G&A (BR-HO-01); tidak punya baris laba.
- **Konsolidasi:** EBITDA = Σ laba kebun + Σ laba ternak − G&A Head Office di luar bunga;
  Laba sebelum penyusutan & pajak = EBITDA − beban bunga & bank. Penyusutan dan pajak di luar cakupan RKAP v1.0.
- **Proyek tanam ulang** tidak tampil di laba rugi; seluruh biayanya CAPEX.

CAPEX tetap mengurangi **posisi cash** di laporan arus kas (FR-LAP-07) karena uangnya benar-benar keluar.

**BR-STR-01 — Struktur pos anggaran (K-35).** Anggaran tahunan disajikan dalam struktur baku berikut. Pemetaan ke
pos anggaran ditetapkan per **kelompok kegiatan** (default dari master kegiatan, dapat diubah Admin), sehingga satu
pusat biaya dapat terbagi ke beberapa pos (mis. Pemeliharaan TM → A3, A4, A5).

| Pos | Nama | Isi (pusat biaya / kelompok asal) | Ukuran |
| :--- | :--- | :--- | :--- |
| **P1** | Penjualan TBS | Produksi × harga TBS kebun (BR-PND-01) | Rp, Rp/kg |
| **P2** | Pendapatan lain-lain | Pusat biaya Pendapatan Lain-lain: bibit, limbah batang, sewa alat, dll. — nominal per bulan | Rp |
| **P3** | Pendapatan ternak | Unit Ternak | Rp |
| **A1** | Panen & potong buah | Pusat biaya Panen (upah potong & kutip brondolan, premi, alat panen) | Rp, Rp/kg |
| **A2** | Pengangkutan TBS | Pusat biaya Angkutan dan Traksi (langsir internal, angkut ke PKS pembeli, timbang) | Rp, Rp/kg |
| **A3** | Pemupukan | Kelompok pemupukan di Pemeliharaan TM (bahan + upah aplikasi) | Rp, Rp/ha |
| **A4** | Pemeliharaan tanaman & areal | Kelompok Pemeliharaan TM lainnya: gulma, HPT, tunas, konservasi | Rp, Rp/ha |
| **A5** | Infrastruktur kebun | Kelompok jalan, jembatan & parit di Pemeliharaan TM; templat biaya umum kelompok 4–6 (rumah, bangunan kantor, jalan/jembatan/saluran air utama) | Rp, Rp/ha |
| **A6** | Biaya umum kebun | Gaji staf & karyawan (templat kelompok 1–2); templat biaya umum kelompok 3 dan 7–15 | Rp, Rp/ha |
| **T** | Biaya ternak | Unit Ternak | Rp, Rp/ekor |
| **B1** | Gaji & tunjangan Head Office | HO | Rp |
| **B2** | Biaya umum & administrasi Head Office | HO: kantor, audit, konsultan, perizinan HGU/ISPO, pemasaran | Rp |
| **B3** | Beban bunga & bank | HO: bunga pinjaman dan administrasi bank — nominal per bulan | Rp |
| **C1** | Pemeliharaan TBM | Pemeliharaan TBM-n | Rp, Rp/ha |
| **C2** | Bibitan | Bibitan | Rp, Rp/pokok |
| **C3** | Tanam ulang | Investasi/Tanam Ulang (WBD) | Rp, Rp/ha |
| **C4** | Investasi non-tanaman | Pusat biaya Investasi Non-Tanaman: bangunan, kendaraan/truk, alat berat, peralatan | Rp |

Baris hasil: **Laba kotor kebun** = P1 + P2 − (A1…A6); **EBITDA** dan **Laba sebelum penyusutan & pajak** menurut
BR-HIT-07; **Total CAPEX** = C1…C4. Biaya yang kelompoknya belum punya pos tampil di baris *Belum terpetakan* dan
diperingatkan saat validasi (FR-VAL-01).

**BR-STR-02 — KPI anggaran (K-35).** Halaman anggaran tahunan menampilkan: COP kebun Rp/kg (BR-HIT-06), HPP lapangan
Rp/kg, harga jual TBS Rp/kg, biaya produksi kebun Rp/ha TM, EBITDA per ha TM, CAPEX per ha, serta dua KPI kebun penjual
TBS (K-37):
- **Potongan sortasi** (%) = potongan PKS ÷ berat TBS yang dikirim (bruto − tara). Kebun tidak memiliki timbangan;
  seluruh berat (bruto, tara, potongan, netto) dan harga berasal dari **surat pengantar (SP) yang diterbitkan PKS**
  pembeli dan dicatat di Aplikasi Panen. Anggaran = **target potongan sortasi** per kebun (asumsi tahunan, FR-DAT-09).
- **Harga bersih** (Rp/kg TBS dikirim) = (pendapatan penjualan TBS − biaya pengangkutan A2) ÷ berat TBS yang dikirim.
  Realisasi memakai pendapatan versi SP dan berat dari SP; anggaran = (P1 − A2) ÷ kg produksi × (1 − target potongan
  sortasi).

**BR-HIT-08 — Baris nominal bulanan (gaji staf & biaya umum, K-26).** Pusat biaya *Gaji staf & karyawan kebun* dan *Biaya umum* mengikuti templat RKAP Biaya Umum: setiap item diisi **nominal per bulan** (Jan–Des), tanpa volume × tarif. Jumlah setahun = penjumlahan 12 bulan; fasing = nilai bulanan yang diisi (BR-FAS-01 e). Item tetap harus berada di bawah kelompok templat dan terpetakan ke satu sub-kategori PDO (FR-RKP-05). Layar menyediakan bantuan isi *rata 12 bulan* dari satu nilai bulan.

**BR-HO-01 — Head Office hanya biaya (K-25).** HO bukan unit penghasil pendapatan. Setiap tampilan rincian HO hanya menampilkan anggaran, realisasi, dan selisih **biaya** (serta sisa anggaran setahun); produksi, pendapatan, Rp/kg, HPP, surplus/minus, posisi cash, dan profit/loss tidak ditampilkan. Pada tampilan konsolidasi (seluruh RKAP, dasbor), biaya HO tetap mengurangi pendapatan perusahaan.

**BR-TRK-01 — Unit Ternak (K-35, K-36).** Ternak adalah unit usaha tersendiri — unit PDO **`KP-Ternak`** — bukan pusat biaya di dalam unit kebun.
Unit Ternak punya RKAP sendiri: pendapatan ternak (nominal per bulan) dan biaya ternak (baris rincian, ukuran Rp/ekor),
dipetakan ke sub-kategori PDO unit Ternak untuk pagu. Unit Ternak tidak menampilkan produksi TBS, ton/ha, HPP, maupun
COP. Pada tampilan konsolidasi, pendapatan dan biaya ternak masuk P3 dan T. Kebun tidak lagi menganggarkan ternak di
unitnya. Gaji staf & biaya umum unit ternak disusun dengan templat RKAP Biaya Umum (FR-RKP-11, K-41) dan masuk pos T.

**BR-PRD-01 — Produksi.** Kg setahun = target kg/ha × luas TM (per blok bila tersedia, atau per unit).
Tandan = kg ÷ BJR. Kg per bulan = kg setahun × sebaran bulanan (%), sebaran default dari realisasi tahun
sebelumnya dan dapat diubah. Total sebaran wajib 100%.

**BR-PRD-02 — Hari kerja.** Hari panen efektif per bulan = hari kalender − hari Minggu − hari libur yang
ditetapkan di kalender kerja tahun anggaran.

**BR-PND-01 — Pendapatan.** Asumsi harga TBS (Rp/kg) ditetapkan Manajer Keuangan **satu angka untuk satu tahun
anggaran, per kebun**; kebun yang berbeda boleh berbeda harga, semua unit dalam satu kebun memakai harga yang
sama (K-18). Pendapatan TBS per bulan = kg produksi bulan × harga TBS kebunnya. Harga TBS hanya ditetapkan untuk
**unit penghasil TBS**: Head Office, unit ternak (`KP-Ternak`), dan unit proyek tanam ulang (`SS-RPL`) tidak
memerlukan harga TBS (K-41); kebun yang tidak memiliki unit penghasil TBS tidak tampil di tabel harga TBS.

**BR-PND-02 — Dua versi realisasi pendapatan (K-23).** Realisasi pendapatan TBS dicatat dan ditampilkan **terpisah**:
(a) *versi SP* — dari Aplikasi Panen: berat netto PKS × harga pada surat pengantar TBS; (b) *versi transfer* — dari
Mekari: nilai yang benar-benar diterima/ditransfer pabrik. Selisih (b − a) ditampilkan per bulan per unit. Capaian
pendapatan terhadap anggaran dan surplus memakai versi transfer; bila versi transfer bulan itu belum tersedia,
ditandai dan versi SP ditampilkan sebagai sementara. Nilai kedua versi per bulan disimpan sebagai snapshot saat bulan
ditutup agar pembandingan tetap dapat ditelusuri. Bulan ditutup otomatis pada tanggal 10 bulan berikutnya; Manajer Keuangan
dapat **membuka ulang** dan **menutup kembali** periode (diaudit), dan periode yang dibuka ulang secara manual tidak ditutup
otomatis oleh sistem (K-32).

**BR-FAS-01 — Fasing.** Total baris dibagi ke bulan dengan salah satu metode: (a) **mengikuti RKB** kegiatan —
proporsi volume per bulan; (b) **rata 12 bulan**; (c) **bulan tertentu** (mis. THR di satu bulan); (d)
**mengikuti produksi** — proporsi kg bulanan (untuk upah panen, muat, angkutan); (e) **nilai bulanan langsung** — untuk
baris nominal bulanan BR-HIT-08 (gaji staf & biaya umum); (f) **rata mulai–selesai** — item WBD tanam ulang dibagi rata dari
bulan rencana mulai sampai bulan rencana selesai; item tanpa jadwal masuk bulan pertama proyek (K-29). Total fasing wajib
sama dengan total baris.

## 7. Harga satuan dan norma

**BR-HRG-01 — Daftar harga per kebun per tahun.** Harga satuan (bahan, alat, BBM, jasa; upah HK dibaca dari Aplikasi Panen — K-22) disimpan
per kebun per tahun anggaran, beserta satuan harga dan isi kemasan. Semua unit dalam satu kebun memakai harga
yang sama (K-07).

**BR-HRG-02 — Penyeragaman saat impor.** Bila hasil impor memuat harga berbeda untuk bahan yang sama di satu
kebun, dipakai **harga termahal**; seluruh baris kebun itu menyesuaikan, dan perbedaannya dilaporkan di
pratinjau impor.

**BR-HRG-03 — Identitas bahan.** Bahan dikenali dari master bahan (kode), bukan dari teks uraian. Saat impor,
teks uraian dicocokkan ke master bahan; baris yang tidak cocok atau janggal (harga menyimpang jauh dari harga
bahan yang sama di kebun lain) harus dikonfirmasi penyusun sebelum disimpan. *Contoh nyata: di file TM
Binanga dan JM, baris "Bahan : Dolomit" Rp 147.500/sak sebenarnya Rock Phosphate; tanpa aturan ini harga
termahal dolomit Binanga akan salah.*

**BR-HRG-04 — Norma dan dosis.** Dosis pupuk per blok per semester (rekomendasi PPKS) dan norma kerja (HK/ha,
pokok/kep) disimpan sebagai data dasar dan menjadi nilai default dosis baris rincian.

## 8. Siklus RKAP dan alur persetujuan

```
Buka tahun anggaran → Siapkan data dasar (areal, harga, norma, kalender, asumsi)
→ Susun / impor per unit (Manajer Kebun) → Lengkapi HO, umum, investasi, harga TBS (Manajer Keuangan)
→ Ajukan RKAP konsolidasi (Manajer Keuangan)
→ Persetujuan Direktur Operasional & Direktur Keuangan → Disahkan → Berlaku (dipakai PDO)
→ Revisi bila perlu (alur yang sama) → versi baru Berlaku, versi lama Diarsipkan
```

**Status RKAP per tahun anggaran:** `Draf` → `Diajukan` → `Disetujui Sebagian` → `Disahkan` (= Berlaku) /
`Dikembalikan` (kembali ke `Draf`) ; versi yang digantikan revisi menjadi `Diarsipkan`.

**BR-APR-01** — Pengajuan hanya bila semua unit dalam cakupan berstatus *siap* (lolos validasi FR-VAL) dan total
fasing setiap baris sama dengan totalnya.
**BR-APR-02** — Persetujuan Direktur Operasional dan Direktur Keuangan berjalan **paralel** (tanpa urutan);
RKAP disahkan setelah **kedua** direktur menyetujui (K-15). Selama baru satu yang menyetujui, status
`Disetujui Sebagian`.
**BR-APR-03** — Penolakan oleh salah satu direktur mengubah status RKAP menjadi `Dikembalikan` dengan alasan wajib; RKAP
dapat diubah dan diajukan ulang; persetujuan yang sudah diberikan gugur.
**BR-APR-04** — Pengguna tidak dapat menyetujui RKAP yang ia ajukan sendiri.
**BR-APR-05** — RKAP yang `Disahkan` terkunci; perubahan hanya lewat revisi.
**BR-REV-01** — Revisi menyalin versi berlaku menjadi draf baru (R1, R2, …), menyimpan alasan revisi, dan
melalui alur persetujuan yang sama. Selama revisi diproses, versi lama tetap berlaku untuk PDO.
**BR-REV-02** — Laporan perbandingan versi (sebelum vs sesudah revisi) tersedia per baris, kelompok, pusat
biaya, dan sub-kategori PDO.

## 9. Kebutuhan fungsional

### 9.1 Data dasar (milik RKAP — K-09, kecuali blok, hari libur, dan tarif upah yang dibaca dari Aplikasi Panen — K-22)

| Kode | Kebutuhan |
| :--- | :--- |
| FR-DAT-01 | Menampilkan **kebun** dan anggota unitnya dari PDO (kebun dan unit dikelola di PDO, tidak dibuat di RKAP — K-14). |
| FR-DAT-02 | Menampilkan **blok** per unit dari Aplikasi Panen lewat MCP (kode, tahun tanam, luas, jumlah pokok, status). Blok dikelola di Aplikasi Panen, tidak dibuat di RKAP (K-22). Komposisi pokok (produktif, sisipan, jantan, mati) yang belum ada di Panen diusulkan sebagai perubahan Aplikasi Panen. |
| FR-DAT-03 | Membuat **areal statemen** per tahun anggaran: fase tiap blok untuk tahun itu (TM, TBM I/II/III, bibitan, tanam ulang) yang merujuk ID blok Aplikasi Panen, ditambah luas non-tanaman (kantor, perumahan, bibitan, jalan); dapat disalin dari tahun sebelumnya. Fase **ditetapkan penyusun** (disalin dari tahun sebelumnya lalu disesuaikan); sistem tidak menaikkan fase secara otomatis. Luas & pokok dibaca dari Panen dan hanya disimpan sebagai snapshot saat areal statemen dibuat untuk ketertelusuran, bukan sebagai master; data ancak panen tidak dikelola di RKAP (K-22, K-31). |
| FR-DAT-04 | Mengelola **master kegiatan** per pusat biaya (kode, nama, satuan basis, sub-kategori PDO default). |
| FR-DAT-05 | Mengelola **master bahan/alat** (kode, nama, satuan, isi kemasan, jenis: pupuk/herbisida/insektisida/BBM/suku cadang/…), dan **satuan** baku beserta sinonim untuk impor (Pkk = Pokok, Pc = Pcs = Bh, Ltr = Liter). |
| FR-DAT-06 | Mengelola **daftar harga bahan/alat/BBM/jasa** per kebun per tahun (BR-HRG-01). **Tarif upah pekerjaan** dibaca dari Aplikasi Panen (TarifPekerjaan, per unit) lewat MCP dan tidak disimpan ulang di RKAP (K-22); UMK, faktor upah mandor, dan kenaikan upah dihitung di kertas kerja; RKAP menerima angka hasilnya sebagai tarif baris (K-43). |
| FR-DAT-07 | Mengelola **norma & dosis**: rekomendasi pupuk per blok per semester, norma kerja. |
| FR-DAT-08 | **Kalender kerja**: hari libur dibaca dari Aplikasi Panen (HariLibur) lewat MCP (K-22); RKAP menghitung hari efektif per bulan (BR-PRD-02). |
| FR-DAT-09 | Mengelola **asumsi tahunan** di layar *Kalender Kerja & Asumsi Data Keuangan*: harga TBS Rp/kg per kebun yang memiliki unit penghasil TBS (satu angka setahun — BR-PND-01, K-41), **target potongan sortasi** % per kebun (BR-STR-02, K-37). UMK, faktor upah mandor, dan kenaikan upah **bukan** asumsi RKAP (K-43). |

### 9.2 Impor Excel (K-11)

| Kode | Kebutuhan |
| :--- | :--- |
| FR-IMP-01 | Menyediakan **templat Excel baku** per jenis RKAP (Areal Statemen, Produksi, Pemel. TM, Pemel. TBM, Bibitan, Panen, Angkutan, Traksi, Ternak, Gaji & Umum, Investasi/Tanam Ulang, HO, RKB) dengan kolom sesuai BR-HIT-01. Templat **Gaji & Biaya Umum** = `data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx` (15 kelompok, item per baris, kolom Jan–Des + Jumlah); impor membaca nilai per bulan dan memeriksa Jumlah = Σ bulan (K-26). |
| FR-IMP-02 | Mengimpor **format Excel kebun yang sudah ada** (RKAP 2027, `data/*.xlsx`) untuk migrasi, dengan pemetaan kolom Regk/Uraian/Satuan/Volume/Dosis/Kebutuhan/Tarif/Rotasi/Total. |
| FR-IMP-03 | **Validasi**: struktur & kolom wajib, satuan dikenal, bahan cocok ke master (BR-HRG-03), sub-kategori PDO terisi, fasing 100%. |
| FR-IMP-04 | **Hitung ulang** setiap baris dengan BR-HIT-01 dan menampilkan selisih terhadap angka Excel per baris dan per kelompok. |
| FR-IMP-05 | **Penyeragaman harga** per kebun (BR-HRG-02) dengan daftar perubahan harga yang diterapkan. Penyeragaman hanya mengubah baris pada versi Draf/Dikembalikan; versi terkunci tidak berubah. Harga yang menyimpang > X% (ambang kewajaran FR-VAL-02, default 20%) dari bahan yang sama di kebun lain menjadi peringatan. Berkas lama tanpa fasing diberi fasing rata 12 bulan. Sub-kategori PDO yang tidak dapat dipastikan dipilih penyusun, tidak ditebak sistem (K-30). |
| FR-IMP-06 | **Pratinjau** sebelum simpan: ringkasan per pusat biaya, daftar galat (memblokir) dan peringatan (perlu konfirmasi). Penyusun dapat membetulkan pemetaan di layar, mengunggah ulang, atau **membatalkan** batch yang belum disimpan. Angka Excel ditampilkan sebagai pembanding; nilai yang disimpan selalu hasil hitung ulang (FR-IMP-04). Riwayat batch per unit dapat dilihat. |
| FR-IMP-08 | **Tujuan data non-biaya** (K-30): data **areal** dalam berkas tidak disimpan (luas & pokok milik Aplikasi Panen; fase diisi lewat FR-DAT-03); **histori produksi** disimpan sebagai histori; **rencana produksi** dan **RKB** menimpa isi versi Draf untuk unit/kegiatan × blok yang sama setelah konfirmasi penyusun. |
| FR-IMP-07 | Menyimpan **berkas sumber** dan log impor (siapa, kapan, versi, hasil validasi) untuk jejak audit. |

### 9.3 Penyusunan RKAP

| Kode | Kebutuhan |
| :--- | :--- |
| FR-RKP-01 | Membuka tahun anggaran dan membuat RKAP draf per unit, kosong atau disalin dari RKAP tahun lalu. Daftar unit RKAP menampilkan per unit, berurutan: status (dengan kelengkapan isi), produksi TBS (kg), **ton/ha** (produksi ÷ luas TM areal statemen), **pendapatan TBS = produksi kg × harga TBS per kg kebun unit tersebut** (BR-PND-01, K-18; bila harga kebun belum ditetapkan, pendapatan ditandai belum dihitung), **Rp/kg** (harga TBS kebun), **biaya operasional (OPEX)**, **CAPEX**, **COP kebun Rp/kg** (BR-HIT-06), dan **Laba** (BR-HIT-07), ditutup baris total RKAP. Unit Ternak dan Head Office tampil dengan kolom yang relevan saja (BR-TRK-01, BR-HO-01). |
| FR-RKP-02 | **Tampilan Level 1 (nominal)**: pohon Unit → Pusat biaya → Kelompok kegiatan dengan total setahun dan 12 bulan. |
| FR-RKP-03 | **Tampilan Level 2 (rincian)**: dari nominal mana pun dapat dibuka baris rinciannya beserta rumus (volume × dosis ÷ konversi × rotasi × tarif × alokasi) dan sumber tiap angka (areal statemen, harga satuan, norma, input manual). |
| FR-RKP-04 | Menambah/mengubah/menghapus baris rincian di layar (selain lewat impor), dengan perhitungan otomatis BR-HIT-01. Penyusun juga dapat **menambah dan menghapus kelompok kegiatan** di layar dengan **memilih dari master kegiatan** pusat biaya itu — tanpa nama bebas; pos anggaran mengikuti pos default kegiatan; kelompok yang masih berisi rincian tidak dapat dihapus (K-42). Impor Excel hanya untuk data awal. |
| FR-RKP-05 | Memetakan setiap baris ke **satu sub-kategori PDO** (default dari master kegiatan/bahan). |
| FR-RKP-06 | Mengatur **fasing** baris (BR-FAS-01) dan melihat hasil per bulan. |
| FR-RKP-07 | **RKB**: volume kegiatan per blok per bulan (rencana); menjadi sumber fasing metode (a). Kolom realisasi RKB diisi dari aplikasi panen & perawatan bila integrasi tersedia (IS-07). |
| FR-RKP-08 | **RKAP Produksi** per unit: histori realisasi (impor), target kg/ha, BJR, sebaran bulanan, kg & tandan per bulan, hari panen (BR-PRD-01/02). |
| FR-RKP-09 | **Pendapatan** dihitung otomatis (BR-PND-01). |
| FR-RKP-10 | **Investasi & tanam ulang**: membuat **proyek tanam ulang** per tahun anggaran (nama, unit induk, blok & luas yang ditanam ulang, unit PDO pengendali). Anggarannya disusun dalam struktur **WBD** (kelompok pekerjaan → item: kode, uraian, satuan, volume, tarif, biaya, jadwal rencana mulai–selesai). **Struktur awal** disalin dari proyek tanam ulang di aplikasi PMO lewat MCP (`barumun-pmo`; saat ini satu proyek: *Tanam Ulang Sosa 2026*, 8 kelompok, 93 item). Penyusun dapat **menambah dan menghapus kelompok maupun item pekerjaan**, serta mengubah volume dan tarif. Ditandai belanja modal; blok yang masuk proyek berubah fase menjadi *Tanam Ulang* di areal statemen unit induk (K-17, K-24). |
| FR-RKP-11 | **Gaji staf & biaya umum kebun** (K-26): disusun per unit kebun dengan templat RKAP Biaya Umum — 15 kelompok: (1) gaji & biaya sosial karyawan tetap per jabatan Asisten, KTU, Krani, Humas, Centeng (gaji, perobatan, perbaikan sepeda motor, insentif, lembur, vooding, THR, bonus, piket lebaran) dan BPJS; (2) biaya sosial karyawan tidak tetap; (3) perjalanan dinas; (4) pemeliharaan bangunan rumah; (5) pemeliharaan bangunan kantor/perusahaan; (6) pemeliharaan jalan, jembatan & saluran air utama (di luar jalan produksi); (7) perlengkapan & peralatan kecil; (8) iuran & sumbangan; (9) pajak (PBB kebun); (10) keamanan; (11) penerangan; (12) air; (13) tamu; (14) rapat & konsumsi; (15) lain-lain. Kelompok 1–2 masuk pusat biaya *Gaji staf & karyawan kebun*, 3–15 masuk *Biaya umum*. Templat yang sama berlaku untuk **KP, KP-Ternak, BN, JM, dan SS** (K-27, K-41); pada unit ternak biayanya masuk pos **T** (BR-TRK-01). Diisi nominal per bulan (BR-HIT-08), dapat diimpor (FR-IMP-01) atau diketik di layar; penyusun dapat menambah item di dalam kelompok. **Head Office** memakai pusat biaya gaji staf HO dan biaya umum HO (format templat HO belum ada, K-12; BR-HO-01). |
| FR-RKP-12 | **Ringkasan otomatis**: Rp/ha, Rp/pokok, Rp/ekor, Rp/kg, HPP lapangan, dan COP kebun (BR-HIT-05/06). |
| FR-RKP-15 | **Pos baru (K-35)**: (a) *Pendapatan lain-lain* per unit kebun — item per baris, nominal per bulan seperti BR-HIT-08, tidak dipetakan ke sub-kategori PDO; (b) *Investasi non-tanaman* per unit (termasuk HO) — baris rincian BR-HIT-01, dipetakan ke sub-kategori PDO; (c) *Beban bunga & bank* di Head Office — nominal per bulan; (d) RKAP **unit Ternak** (BR-TRK-01). |
| FR-RKP-16 | **Pos anggaran per kelompok kegiatan** (BR-STR-01): master kegiatan dan kelompok punya atribut pos anggaran; Admin dapat mengubahnya; penyusun melihat pos tiap kelompok di pohon anggaran. |
| FR-RKP-13 | Catatan/komentar per baris dan per kelompok selama penyusunan dan peninjauan. |
| FR-RKP-14 | **WBD untuk PMO**: setelah RKAP *Disahkan*, WBD proyek tanam ulang dapat **diimpor oleh aplikasi PMO** sebagai baseline proyek lewat tool `barumun-rkap.get_wbd_proyek`, sehingga anggaran tidak diunggah atau diinput ulang di PMO. Revisi RKAP yang mengubah WBD menghasilkan versi WBD baru yang dapat diimpor ulang PMO sebagai baseline berikutnya. Kode item dipertahankan antar versi agar realisasi di PMO tetap terhubung (K-24). |

### 9.4 Validasi

| Kode | Kebutuhan |
| :--- | :--- |
| FR-VAL-01 | Unit dinyatakan *siap* bila: areal statemen terisi, semua baris punya sub-kategori PDO, semua kelompok kegiatan punya pos anggaran (BR-STR-01), fasing = total, tidak ada galat impor tersisa, produksi (untuk unit ber-TM) terisi. |
| FR-VAL-02 | Peringatan kewajaran: Rp/ha atau Rp/kg menyimpang > X% dari tahun lalu atau dari unit sejenis; harga ditimpa manual; dosis berbeda dari rekomendasi. Nilai X diatur Admin. |

### 9.5 Persetujuan & revisi

| Kode | Kebutuhan |
| :--- | :--- |
| FR-APR-01 | Mengajukan RKAP konsolidasi (BR-APR-01). |
| FR-APR-02 | Menyetujui / menolak dengan alasan (BR-APR-02/03/04); notifikasi WhatsApp ke pihak terkait, memakai gateway yang sama dengan PDO. |
| FR-APR-03 | Riwayat persetujuan yang tidak dapat diubah (siapa, kapan, aksi, alasan). |
| FR-APR-04 | Membuat revisi (BR-REV-01) dan laporan perbandingan versi (BR-REV-02). |

### 9.6 Pengendalian PDO (K-03)

| Kode | Kebutuhan |
| :--- | :--- |
| FR-PDO-01 | RKAP menyediakan **layanan pagu**: anggaran per unit × sub-kategori PDO × bulan dari versi *Berlaku*. |
| FR-PDO-02 | RKAP membaca **tiga angka utama PDO** per unit × sub-kategori × bulan lewat MCP PDO (tidak menyalin tabel PDO — K-01): **pengajuan**, **yang ditransfer** (dana yang benar-benar dikirim HO ke kebun untuk PDO tersebut — bisa lebih kecil dari pengajuan yang disetujui), dan **realisasi**. |
| FR-PDO-03 | PDO menampilkan anggaran, terpakai, dan sisa per sub-kategori pada form PDO dan PDO Tambahan, serta menandai baris yang melampaui. *(dikerjakan di PDO — SRS Penyempurnaan PDO)* |
| FR-PDO-04 | Perlakuan pelampauan mengikuti BR-PGU-01 s.d. BR-PGU-04. *(dikerjakan di PDO)* |
| FR-PDO-05 | Item PDO yang sub-kategorinya tidak dianggarkan untuk unit itu ditandai "di luar RKAP" dan diperlakukan sebagai pelampauan (pagu = 0). |
| FR-PDO-06 | **Menyambungkan sub-kategori PDO ke anggaran pada versi *Berlaku*** (K-39): layar *Pemetaan Sub-kategori PDO* untuk **Manajer Keuangan**, berisi (a) daftar sub-kategori PDO aktif yang belum punya pagu di unit tertentu, dan (b) daftar baris anggaran unit itu beserta sub-kategori PDO-nya sekarang. Manajer Keuangan **memindahkan** sub-kategori PDO sebuah baris anggaran; pagu dihitung ulang seketika. Tidak membuat anggaran baru (BR-PGU-05), tidak memerlukan revisi, dan wajib beralasan. |

**Aturan pagu (K-13):**

**BR-PGU-01 — Basis kumulatif.** Pengecekan per unit × sub-kategori PDO. *Pagu s.d. bulan* = jumlah anggaran
Januari s.d. bulan periode PDO. *Terpakai* = jumlah nominal baris PDO (bulanan + Tambahan) berstatus diajukan
s.d. final pada tahun yang sama, s.d. bulan periode PDO, termasuk pengajuan yang sedang dicek. Sisa = pagu − terpakai.

**BR-PGU-02 — Melampaui pagu s.d. bulan → peringatan.** Baris yang membuat terpakai > pagu s.d. bulan boleh
diajukan dengan **justifikasi wajib** per sub-kategori. Justifikasi dan besaran pelampauan tampil di setiap
tahap approval PDO dan tercatat di riwayat.

**BR-PGU-03 — Melampaui pagu setahun → diblokir.** Baris yang membuat terpakai > total anggaran setahun
sub-kategori itu tidak dapat diajukan. Jalan keluarnya revisi RKAP (BR-REV-01).

**BR-PGU-05 — Pemetaan ulang tidak mengubah nilai anggaran (K-39).** Memindahkan sub-kategori PDO sebuah baris
anggaran memindahkan pagu dari sub-kategori lama ke sub-kategori baru, bulan per bulan, **tanpa menambah atau
mengurangi satu rupiah pun**: total anggaran unit per bulan sebelum dan sesudah harus sama persis, dan sistem
membatalkan perubahan bila tidak. Karena itu tindakan ini boleh dilakukan Manajer Keuangan sendiri pada versi
*Berlaku* tanpa rantai persetujuan — berbeda dari menambah anggaran, yang tetap menuntut revisi (BR-REV-01).
Setiap perubahan dicatat lengkap (baris, sub-kategori lama, sub-kategori baru, alasan, pelaku, waktu) dan muncul
di laporan perbandingan versi. Pagu yang sudah disimpan bersama PDO yang terlanjur diajukan tidak berubah
(BR-PGU-04), sehingga pemetaan ulang tidak pernah membuat PDO yang sudah lolos menjadi melampaui secara surut.
Layar menampilkan dampaknya sebelum disimpan: pagu sub-kategori asal turun dari berapa ke berapa, dan berapa
yang sudah terpakai di sana.

**BR-PGU-04 — Dasar angka.** Pengecekan memakai pengajuan (komitmen), bukan realisasi, dan memakai versi RKAP
yang *Berlaku* saat PDO diajukan. Angka pagu yang dipakai disimpan bersama PDO saat diajukan agar pemeriksaan
dapat ditelusuri meskipun RKAP kemudian direvisi.

### 9.7 Laporan & dasbor

| Kode | Kebutuhan |
| :--- | :--- |
| FR-LAP-01 | Dasbor RKAP: kartu ringkasan berurutan **Produksi TBS, Pendapatan, Biaya operasional (OPEX), COP kebun Rp/kg, Laba (EBITDA), CAPEX** (BR-HIT-06/07, K-35) untuk seluruh RKAP, dengan rincian per kebun/unit; status penyusunan & persetujuan per unit. Dasbor memakai versi **Berlaku**; bila tahun itu belum punya versi Berlaku, penyusun dan penyetuju melihat versi **Draf terakhir** dengan label *Draf — belum disahkan*, sedangkan peran lain melihat keterangan bahwa RKAP belum disahkan (K-29). |
| FR-LAP-02 | **Anggaran vs pengajuan vs ditransfer vs realisasi PDO** per unit × sub-kategori × bulan dan kumulatif (serapan %); kolom *Ditransfer* menampilkan juga selisih pengajuan yang belum ditransfer. |
| FR-LAP-03 | **Produksi RKAP vs realisasi** per unit per bulan; realisasi = berat netto PKS dari Aplikasi Panen (`barumun-panen`), beserta janjang, BJR, dan hari panen. |
| FR-LAP-04 | Cetak/ekspor RKAP per unit dalam susunan lembar yang dikenal kebun (Areal Statemen, Produksi, Pemel. TM, Panen, Angkutan, HPP, RKB) — Excel & PDF. |
| FR-LAP-05 | Rekap konsolidasi perusahaan per pusat biaya dan per kategori/sub-kategori PDO. |
| FR-LAP-06 | Perbandingan versi (BR-REV-02) dan perbandingan dengan tahun lalu. |
| FR-LAP-07 | **Anggaran & realisasi per bulan**: untuk tiap bulan dan kumulatif s.d. bulan terakhir yang ada realisasinya, tampilkan **produksi TBS, pendapatan, biaya, dan surplus (pendapatan − biaya)** — kartu ringkasan pendapatan, biaya, dan **surplus/minus (posisi cash)** s.d. bulan terakhir, masing-masing menampilkan realisasi, anggaran, capaian %, dan bilah capaian; kartu surplus/minus juga menampilkan selisih terhadap anggaran dan status *Sesuai / di atas anggaran* atau *Di bawah anggaran*; tabel disajikan dalam **format arus kas**: baris uraian **PENDAPATAN** (produksi TBS; pendapatan versi SP, versi Mekari, dan selisih Mekari − SP; total pendapatan), **BIAYA** dipisah **OPEX** (per pos anggaran A1–A6, T, B1–B3, dapat dirinci per unit) dan **CAPEX** (C1–C4), dengan total biaya = OPEX + CAPEX (K-35), dan **POSISI CASH** (posisi cash bulan berjalan = pendapatan − total biaya; posisi cash s.d. bulan tersebut = kumulatif); **bulan dijadikan kolom**, tiap bulan berisi Anggaran | Realisasi | Selisih (Realisasi − Anggaran), ditutup kolom Total s.d. bulan terakhir dan Anggaran setahun; selisih yang tidak menguntungkan ditandai merah; posisi cash memakai pendapatan versi Mekari (BR-PND-02); grafik anggaran vs realisasi pendapatan dan biaya per bulan. **Filter: Semua, per Kebun (Kota Pinang, Binanga, Janji Matogu, Sosa — K-38), per Unit dalam kebun (mis. KP dan KP-Ternak di Kebun Kota Pinang), dan Head Office** — filter Head Office hanya menampilkan biaya: kartu biaya, selisih biaya, sisa anggaran setahun, grafik biaya, dan tabel biaya per bulan (BR-HO-01); rincian per unit untuk kebun dengan lebih dari satu unit — Kota Pinang (KP, KP-Ternak) dan Sosa (SS, SS-RPL); Binanga dan Janji Matogu masing-masing berisi satu unit (K-38); proyek tanam ulang ikut kebun lokasinya (K-17). Sumber realisasi: produksi dari Aplikasi Panen (berat netto PKS); pendapatan dua versi — SP dari Aplikasi Panen dan transfer pabrik dari Mekari, ditampilkan terpisah beserta selisihnya (BR-PND-02); biaya dari realisasi PDO (IS-12). Dapat diekspor (Excel/PDF). Tombol **Presentasi** membuka tabel ringkasan per bulan dalam layar penuh dengan susunan baris dan kolom yang sama; filter kebun/unit/HO dan rincian biaya per unit tetap dapat diubah di mode ini; Esc menutup mode presentasi. |
| FR-LAP-08 | **Anggaran Tahunan** (K-35): satu halaman yang menyajikan RKAP dalam struktur pos anggaran BR-STR-01 — urutan **Asumsi dasar** (harga TBS per kebun, upah HK, harga pupuk utama, BBM; dari FR-DAT-09 dan harga satuan) → **Pendapatan** (P1–P3) → **OPEX** (A1–A6, laba kotor kebun, T, B1–B3) → **EBITDA** dan laba sebelum penyusutan & pajak → **CAPEX** (C1–C4) → **KPI** (BR-STR-02). Tiap pos dapat dibuka ke **item biaya** (pusat biaya › kelompok kegiatan) beserta subtotalnya; unit asal menjadi rincian di bawah tiap item. Kolom: Rp setahun, Rp/ha TM, Rp/kg TBS, dan % dari total; tampilan alternatif unit sebagai kolom (KP, BN, JM, SS, Ternak, HO, Total) dan tampilan 12 bulan. Tombol **Presentasi** membuka tabel Anggaran per pos dalam layar penuh sebagai satu tabel: baris = pos dan item biaya, kolom = setiap unit dengan Rp, Rp/ha TM, dan Rp/kg TBS unit itu, lalu Total (Rp, Rp/ha TM, Rp/kg TBS, % pendapatan); unit yang belum diisi tetap tampil dengan sel kosong; pos dapat dibuka/ditutup; Esc menutup mode presentasi. Filter Semua / Kebun / Unit; filter HO hanya menampilkan B1–B3 dan C4 (BR-HO-01); filter Ternak hanya P3, T, dan C4 (BR-TRK-01); filter unit kebun tidak menampilkan C3, karena tanam ulang milik unit proyek (K-17). Memakai versi yang sama dengan dasbor (FR-LAP-01). **Ekspor Excel** satu berkas berisi tab **Konsolidasi**, tab per **kebun** yang beranggotakan lebih dari satu unit (Kebun Kota Pinang = KP + KP-Ternak; Kebun Sosa = SS + proyek tanam ulang di lokasinya — K-38), dan tab per **unit** (KP, BN, JM, SS, KP-Ternak, HO, proyek tanam ulang); tiap tab memakai struktur pos yang sama dengan layar dan aturan pos per jenis unit di atas, beserta rincian pusat biaya › kelompok kegiatan di bawah setiap pos. Ekspor PDF mengikuti tampilan layar. |

## 10. Integrasi dan kepemilikan data (K-01)

**Mekanisme (K-20):** semua pengambilan data RKAP dari aplikasi lain dilakukan **lewat MCP** milik aplikasi
pemilik datanya — `barumun-pdo`, `barumun-panen`, `mekari-jurnal`. RKAP memakai tool domain yang bernama
(bukan tool SQL bebas seperti `barumun-panen.query`) agar RKAP tidak bergantung pada struktur tabel aplikasi
lain. Server MCP keempat aplikasi tersebut **sudah berjalan** di server AWS yang sama dengan RKAP (K-21); data yang
belum punya tool cukup ditambahkan sebagai **tool baru di server MCP yang sudah ada**, diusulkan di SRS perubahan
aplikasi pemiliknya — tidak ada server MCP baru (K-32).
Arah sebaliknya (PDO memerlukan pagu dari RKAP) disediakan RKAP sebagai MCP server `barumun-rkap`.

| Data | Pemilik | Cara RKAP memperoleh (MCP) |
| :--- | :--- | :--- |
| Pengguna, peran, login | PDO | Autentikasi lewat PDO (token PDO) — dirinci di SRS; daftar peran: tool MCP PDO baru |
| Unit kebun | PDO | `barumun-pdo.list_units` (ada) |
| Kebun (pengelompokan unit) | PDO | Tool MCP PDO baru — SRS Penyempurnaan PDO (K-14) |
| Kategori, sub-kategori, item biaya | PDO | `barumun-pdo.find_expense_items` (ada); daftar sub-kategori: tool baru |
| Pengajuan & realisasi per unit × sub-kategori × bulan | PDO | Tool MCP PDO baru (agregat); `category_summary` yang ada hanya per kategori |
| Blok, tahun tanam, luas, pokok, status TM/TBM | Aplikasi Panen (K-22) | Tool MCP Panen baru `list_blok` (saat ini hanya lewat tool SQL `query`, yang tidak dipakai RKAP) |
| Hari libur | Aplikasi Panen (K-22) | Tool MCP Panen baru `list_hari_libur` |
| Tarif upah pekerjaan per unit | Aplikasi Panen (K-22) | Tool MCP Panen baru `list_tarif_pekerjaan` |
| Target produksi bulanan per unit | **RKAP** (K-22) | Aplikasi Panen membaca target dari tool `barumun-rkap.get_target_produksi` (RKAP Berlaku); tabel TargetProduksi di Panen tidak lagi diisi manual — perubahan di Aplikasi Panen |
| Realisasi produksi (berat netto PKS, janjang, BJR, hari panen) | Aplikasi Panen | `barumun-panen.get_production_summary`, `get_production_trend`, `get_production_vs_target`, `get_production_by_blok` (ada) |
| Realisasi harga TBS | Aplikasi Panen | `barumun-panen.get_harga_tbs_trend` (ada) |
| Realisasi berat kirim, potongan sortasi, dan netto per bulan (dari SP PKS) | Aplikasi Panen | `barumun-panen.get_realisasi_bulanan` — field tambahan (K-37) |
| Realisasi pemeliharaan vs rencana (volume, HK) | Aplikasi Panen | `barumun-panen.get_pemeliharaan_vs_rencana` (ada) — bahan realisasi RKB |
| Realisasi pendapatan TBS — **versi surat pengantar (SP)** | Aplikasi Panen | `barumun-panen.get_production_summary` (pendapatan TBS = berat netto × harga SP) (K-23) |
| Realisasi pendapatan TBS — **versi transfer pabrik** | Mekari Jurnal | `mekari-jurnal` — mutasi **akun pendapatan TBS per unit kebun** (K-23, K-33) |
| Realisasi pendapatan lain-lain (P2) dan pendapatan ternak (P3) | Mekari Jurnal | `mekari-jurnal` — mutasi akun pendapatan yang dipetakan ke unit dan pos (K-36). PDO tidak mencatat pendapatan |
| Realisasi beban bunga & bank (B3) | Mekari Jurnal | `mekari-jurnal` — mutasi akun beban bunga/administrasi bank yang dipetakan ke Head Office (K-36) |
| Biaya di luar PDO | Mekari Jurnal | `mekari-jurnal` (jurnal/akun) — IS-12 |
| Struktur awal WBD tanam ulang | Aplikasi PMO | Tool MCP PMO baru `get_wbd` (daftar lengkap kelompok & item beserta satuan, volume, biaya, jadwal); tool yang ada (`find_tasks`, `budget_vs_realization`) hanya memuat sebagian kolom (K-24) |
| WBD proyek tanam ulang (anggaran) | **RKAP** | PMO mengimpor dari `barumun-rkap.get_wbd_proyek` (FR-RKP-14) |
| Realisasi biaya & progres proyek tanam ulang | Aplikasi PMO | `barumun-pmo.budget_vs_realization`, `project_dashboard` (ada) — IS-12 |
| Kegiatan RKAP, bahan & harga bahan, norma, asumsi, RKAP, RKB, areal statemen tahun anggaran | RKAP | — |
| Pagu anggaran | RKAP | PDO memanggil tool `barumun-rkap.get_pagu` (FR-PDO-01) |
| Komponen upah | Payroll | Tidak dipakai di versi awal |

**Perubahan yang dibutuhkan di PDO** (ditulis rinci di SRS Penyempurnaan PDO):
1. Peran `DIREKTUR_OPERASIONAL`.
2. Perapian master biaya agar sub-kategori dapat dipetakan bersih ke kegiatan RKAP (K-04) — lihat Lampiran A.
3. Endpoint agregat pengajuan & realisasi per unit × sub-kategori × bulan.
4. Mekanisme autentikasi lintas aplikasi (token untuk aplikasi RKAP).
5. Pengecekan pagu di form PDO / PDO Tambahan, tampilan sisa anggaran, justifikasi pelampauan di approval
   (FR-PDO-03/04/05, BR-PGU-01–04).
6. Entitas **kebun** yang mengelompokkan unit menurut lokasi fisik (Kota Pinang = KP + KP-Ternak;
   Sosa = SS + SS-RPL; Binanga dan Janji Matogu masing-masing satu unit — K-38), terpisah dari `linked_unit_id`.
   Pengelompokan ini adalah dimensi pelaporan, bukan aturan akses: Kerani/Asisten Binanga mengakses JM lewat
   akun unit terpisah seperti sekarang (mis. "Aswan" dan "Aswan JM").

## 11. Kebutuhan non-fungsional

| Kode | Kebutuhan |
| :--- | :--- |
| NFR-01 | Aplikasi web terpisah dengan repositori sendiri (K-01); tumpukan teknologi mengikuti PDO (Laravel, React + TypeScript, PostgreSQL) agar tim dan infrastruktur sama — ditetapkan di SRS. |
| NFR-02 | Bahasa antarmuka Indonesia; format angka Indonesia (titik ribuan, koma desimal); mata uang Rupiah tanpa desimal pada tampilan. |
| NFR-03 | Hak akses per peran dan per unit konsisten dengan PDO (pengguna terikat unit hanya melihat unitnya). |
| NFR-04 | Jejak audit untuk setiap perubahan data dasar, baris anggaran, impor, dan persetujuan. |
| NFR-05 | Perhitungan identik di antarmuka, laporan, ekspor, dan layanan pagu (satu mesin hitung). |
| NFR-10 | Semua MCP server (PDO, Panen, Mekari, dan `barumun-rkap`) di-host di server AWS yang sama dengan aplikasi RKAP (K-21); RKAP memanggilnya sebagai layanan jaringan dengan autentikasi antar-layanan dan akun baca-saja. Setiap panggilan MCP dicatat (tool, parameter, waktu, hasil) dan diberi batas waktu; bila MCP sumber tidak tersedia (mis. Mekari sedang down), layar menampilkan data terakhir yang berhasil dibaca beserta waktunya. |
| NFR-06 | Layanan pagu menjawab < 500 ms per permintaan agar tidak memperlambat form PDO; bila RKAP tidak dapat dihubungi, PDO tetap berjalan dan menandai "anggaran tidak tersedia". |
| NFR-07 | Impor RKAP satu unit (± 700 baris) selesai < 30 detik. |
| NFR-08 | Tampilan nyaman di laptop; tampilan baca di tablet. |
| NFR-11 | **Menu utama** dikelompokkan menurut fungsi: **Overview** (Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Anggaran & Realisasi) → **Penyusunan** (Draft RKAP, Produksi & Pendapatan, Impor Excel, Persetujuan) → **Pengendalian** (Serapan vs PDO, Pemetaan Sub-kategori PDO) → **Data Dasar** (Blok & Areal Statemen, Harga Satuan, Kegiatan, Bahan & Satuan, **Kalender Kerja & Asumsi Data Keuangan** — K-41). Layar *Draft RKAP* adalah daftar unit RKAP FR-RKP-01. |
| NFR-12 | **Menu vertikal (sidebar) dapat disembunyikan dan ditampilkan kembali** lewat tombol ☰ di bilah atas atau pintasan Ctrl/⌘ + B, agar area kerja (tabel lebar, mode Presentasi) mendapat ruang penuh; pilihan diingat per pengguna di peramban. |
| NFR-09 | **Keselarasan dokumen–kode (K-40)**: mockup adalah acuan utama. Setiap perubahan perilaku dimulai dari `issues/`/backlog → **revisi mockup → PRD & SRS disesuaikan mengikuti mockup** → kode (oleh Claude Code); bila mockup dan PRD/SRS berbeda, PRD/SRS yang diselaraskan. Kode merujuk kode FR/BR yang diimplementasikan. |

## 12. Isu terbuka

| Kode | Isu | Usulan awal |
| :--- | :--- | :--- |
| ~~IS-01~~ | ~~Pengecekan PDO terhadap pagu~~ | **Ditutup (K-13)** → BR-PGU-01–04. |
| ~~IS-02~~ | ~~Urutan persetujuan dua direktur~~ | **Ditutup (K-15)** → BR-APR-02: paralel. |
| IS-03 | Pembagian kerja dua penyusun (Manajer Kebun & Manajer Keuangan) — apakah Asisten Kebun ikut mengisi draf unitnya? | Seperti tabel §4; Asisten Kebun boleh mengisi draf unitnya bila diizinkan Manajer Kebun. |
| IS-04 | Apakah anggaran per **blok** (bukan hanya per unit) dibutuhkan untuk laporan biaya per blok? | Versi awal: volume per blok di RKB, nominal per unit/pusat biaya. |
| IS-05 | Kebutuhan bahan dibulatkan ke kemasan utuh (sak/jerigen)? | Tidak dibulatkan pada anggaran; pembulatan untuk pengadaan di luar cakupan. |
| ~~IS-06~~ | ~~Pemetaan Kebun → Unit~~ | **Ditutup (K-14)**: JM dikelola tim Binanga tetapi unit anggaran terpisah; entitas kebun dimiliki PDO (§10 butir 6). |
| ~~IS-07~~ | ~~Bentuk integrasi Aplikasi Panen~~ | **Ditutup (K-20, K-22)**: lewat MCP `barumun-panen`. |
| ~~IS-11~~ | Pemetaan data Mekari ke kebun | **Ditutup (K-33)**: di Mekari setiap **unit kebun** memiliki **akun pendapatan sendiri** — termasuk BN dan JM yang dipisahkan — sehingga realisasi pendapatan versi transfer per unit = mutasi akun pendapatan TBS unit tersebut per bulan. Admin memetakan unit ↔ akun pendapatan sekali. Pembandingan SP vs transfer tersedia per unit dan per kebun. |
| ~~IS-13~~ | ~~Tumpang tindih data dasar dengan Aplikasi Panen~~ | **Ditutup (K-22)**: blok, hari libur, tarif upah milik Aplikasi Panen; target produksi milik RKAP; data dasar Panen disesuaikan dengan Excel RKAP oleh tim Panen. Temuan data saat analisis (blok BN/JM 3 × 2 ha dengan pokok identik; selisih luas/pokok blok KP II A dan II C vs Excel; nama blok TBM KP) diserahkan untuk penyesuaian itu. |
| ~~IS-12~~ | **Ditutup (K-29)** — laporan RKAP memakai realisasi PMO untuk proyek tanam ulang dan mengecualikan unit RPL dari realisasi PDO. Uraian asal: Realisasi biaya yang tidak lewat PDO (gaji staf via Payroll, biaya HO, investasi/tanam ulang) | Biaya unit kebun dari realisasi PDO (konsisten dengan pagu); biaya proyek tanam ulang dari PMO (`budget_vs_realization`, per item WBD); biaya lain di luar PDO dari Mekari Jurnal per akun/tag. Pembayaran proyek tanam ulang juga lewat PDO (unit SS-RPL), sehingga perlu aturan agar tidak terhitung ganda: usulan — laporan RKAP memakai realisasi PMO untuk pusat biaya tanam ulang dan mengecualikan unit RPL dari realisasi PDO. |
| IS-08 | Templat Excel untuk bagian yang belum ada (pendapatan, traksi, investasi, Sosa, SS-RPL, HO) (K-12). Templat gaji staf & biaya umum kebun sudah diterima (K-26). | Disusun bersama mockup; divalidasi tim keuangan Barumun. |
| IS-14 | Kelompok templat biaya umum yang belum punya sub-kategori PDO yang tepat (K-26): jalan/jembatan/saluran air utama, perlengkapan & peralatan kecil (ATK), pajak (PBB), penerangan (genset, listrik), air; BPJS karyawan tercatat di BIAYA UMUM › BANTUAN; perjalanan dinas ada di dua sub-kategori (ANGKUTAN, PERJALANAN, DAN PENGINAPAN dan OPERASIONAL); operator genset di PEMELIHARAAN RUMAH. | Usulan: tambah sub-kategori BIAYA UMUM › JALAN & JEMBATAN UTAMA, PERLENGKAPAN & ATK, PAJAK, PENERANGAN, AIR; pindahkan BPJS ke KARYAWAN › BPJS; satukan perjalanan dinas; pindahkan operator genset ke PENERANGAN. Masuk SRS Penyempurnaan PDO (K-04). Sampai dirapikan, pagu kelompok tersebut belum dapat dikendalikan di PDO. |
| IS-10 | Cara PDO mewakili proyek tanam ulang di lokasi baru (K-17): unit PDO baru per lokasi (mis. `JM-RPL`) atau satu unit RPL yang dipindah lokasinya? Dan sampai tahap mana biaya dicatat di proyek (s.d. tanam/kacangan) sebelum blok kembali menjadi TBM I unit induk? | Satu unit PDO per proyek per lokasi (`<UNIT>-RPL`), supaya histori Sosa dan JM tidak tercampur; proyek mencakup s.d. tanam & kacangan tahun berjalan, pemeliharaan tahun berikutnya masuk Pemel. TBM unit induk. |
| ~~IS-15~~ | Unit Ternak | **Ditutup (K-36)**: unit PDO ternak = **`KP-Ternak`**; pagu memakai sub-kategori PDO yang dipakai unit itu. Pendapatan ternak dianggarkan nominal per bulan per jenis penjualan (usulan awal, dapat disesuaikan tim keuangan). |
| ~~IS-16~~ | Data KPI harga bersih & potongan sortasi | **Ditutup (K-37)**: KPI dipakai. Kebun tidak punya timbangan; berat bruto, tara, potongan, netto, dan harga diambil dari SP yang diterbitkan PKS dan dicatat di Aplikasi Panen — ditambahkan sebagai field `get_realisasi_bulanan`. Biaya angkut = realisasi pos A2. |
| ~~IS-17~~ | Sumber realisasi pos di luar PDO | **Ditutup (K-36)**: **semua realisasi pendapatan bersumber dari Mekari** — PDO hanya untuk pengajuan anggaran bulanan dan pencatatan realisasi biaya, tidak mencatat pendapatan. Realisasi penjualan TBS versi transfer (K-33), pendapatan lain-lain, pendapatan ternak, serta beban bunga & bank diambil dari mutasi akun Mekari yang dipetakan ke unit dan pos anggaran. |
| IS-09 | Pembayaran Hutang Dagang (PHD) di PDO bukan beban periode; apakah dianggarkan di RKAP? | Dianggarkan terpisah sebagai pos arus kas, tidak masuk HPP. |

## Lampiran A — Contoh pemetaan baris RKAP ke sub-kategori PDO (kondisi master PDO saat ini)

Satu kegiatan RKAP dapat pecah ke beberapa sub-kategori PDO; inilah alasan perapian master (K-04).

| Pusat biaya RKAP | Baris contoh | Kategori / sub-kategori PDO saat ini |
| :--- | :--- | :--- |
| Pemel. TM | Upah babat, semprot, memupuk | PEMELIHARAAN/BHL › TANAMAN MENGHASILKAN |
| Pemel. TM | Bahan pupuk, herbisida | PEMBELIAN BAHAN/BARANG › PEMELIHARAAN TM |
| Pemel. TM | Gaji mandor pemeliharaan | PEMELIHARAAN/BHL › MANDOR PERAWATAN |
| Pemel. TBM | Upah & bahan TBM | PEMELIHARAAN/BHL › TANAMAN BELUM MENGHASILKAN; PEMBELIAN BAHAN/BARANG › PEMELIHARAAN TBM |
| Panen | Pemanen, mandor panen, brondolan, pemuat | PANEN › PEMANEN / MANDOR PANEN / KUTIP BRONDOLAN / PEMUAT |
| Panen | Alat panen | PEMBELIAN BAHAN/BARANG › PANEN |
| Angkutan | Supir truk, premi | TRAKSI › SUPIR TRUCK HARIAN |
| Angkutan | BBM truk | PEMBELIAN BAHAN BAKAR MINYAK › TRAKSI |
| Angkutan | Suku cadang & servis truk | PEMBELIAN BAHAN/BARANG › TRAKSI |
| Angkutan | Kawal, uang jalan, konsumsi muat | UANG JALAN, KAWAL, VOUCHER, INSENTIF, & KONSUMSI MUAT › (sub-kategori sesuai) |
| Bibitan | Upah, bahan, BBM mesin air | PEMELIHARAAN/BHL › BIBITAN; PEMBELIAN BAHAN/BARANG › BIBITAN; BBM › BIBITAN |
| Ternak | Anak kandang, petugas; pakan & perawatan | TERNAK › GEMBALA / PENGAWAS; PEMBELIAN BAHAN/BARANG › TERNAK |
| Tanam ulang | Seluruh kegiatan | TANAM ULANG KELAPA SAWIT › (persiapan areal, tanam, mucuna, traksi, …) dan sub-kategori TUK di kategori lain |
| Gaji staf (templat biaya umum kel. 1) | Asisten, KTU, Krani, Humas, Centeng | KARYAWAN › ASISTEN / KTU / KRANI / HUMAS / CENTENG |
| Gaji staf (kel. 1–2) | BPJS karyawan tetap & tidak tetap, perobatan BHL | BIAYA UMUM › BANTUAN (item BPJS KARYAWAN) — usul dipindah ke KARYAWAN › BPJS (IS-14) |
| Biaya umum (kel. 3) | Perjalanan dinas | BIAYA UMUM › ANGKUTAN, PERJALANAN, DAN PENGINAPAN |
| Biaya umum (kel. 4) | Pemeliharaan rumah, sewa rumah | BIAYA UMUM › PEMLIHARAAN RUMAH |
| Biaya umum (kel. 5) | Kebersihan & perbaikan kantor, gudang, bangunan lain | BIAYA UMUM › PEMELIHARAAN KANTOR & BANGUNAAN |
| Biaya umum (kel. 6, 7, 9, 11, 12) | Jalan/jembatan utama, peralatan kecil & ATK, PBB, penerangan, air | belum ada sub-kategori — IS-14 |
| Biaya umum (kel. 8) | Iuran, bantuan mesjid, imam, wirid, sumbangan, kemalangan | BIAYA UMUM › BANTUAN |
| Biaya umum (kel. 10) | Koordinasi Koramil, patok batas, piket lebaran | BIAYA UMUM › KEAMANAN |
| Biaya umum (kel. 13) | Konsumsi & keperluan tamu | BIAYA UMUM › BIAYA TAMU |
| Biaya umum (kel. 14) | Rapat, konsumsi lainnya, syukuran | BIAYA UMUM › RAPAT & KONSUMSI LAINNYA |
| Biaya umum (kel. 15) | Administrasi bank, lain-lain | BIAYA UMUM › LAIN-LAIN |

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 0.1 | 2026-11-26 | Draf pertama dari keputusan K-01–K-12, kode PDO, dan Excel RKAP kebun 2027. |
| 1.0 | 2026-12-07 | **K-43**: UMK, faktor upah mandor, kenaikan upah dihapus dari asumsi RKAP — dihitung di kertas kerja, RKAP menerima angka hasil (peran Manajer Keuangan, BR-HRG-01, FR-DAT-06, FR-DAT-09). |
| 1.0 | 2026-12-07 | **K-42**: FR-RKP-04 — kelompok kegiatan dapat ditambah/dihapus di layar, dipilih dari master kegiatan (tanpa nama bebas). |
| 1.0 | 2026-12-07 | **K-41**: FR-RKP-11 & BR-TRK-01 — templat Gaji & Biaya Umum juga untuk KP-Ternak (pos T); format HO belum ada. BR-PND-01 & FR-DAT-09 — harga TBS hanya untuk unit penghasil TBS (tanpa HO, KP-Ternak, SS-RPL). NFR-11 — menu *Kalender Kerja & Asumsi Data Keuangan*. |
| 1.0 | 2026-12-07 | **K-40**: NFR-09 — mockup acuan utama; alur perubahan menjadi revisi mockup → PRD & SRS menyesuaikan → kode oleh Claude Code. |
| 1.0 | 2026-12-06 | **K-39**: FR-PDO-06 layar *Pemetaan Sub-kategori PDO* (Manajer Keuangan) dan BR-PGU-05 — menyambungkan sub-kategori PDO ke anggaran pada versi *Berlaku* tanpa revisi, dengan nilai anggaran dijaga tetap. Menu Pengendalian (NFR-11) bertambah satu layar. Melengkapi pilihan **blokir** untuk FR-PDO-05. |
| 1.0 | 2026-12-06 | **K-38** (menutup X-04, mengganti K-08): kebun = lokasi fisik yang punya anggaran sendiri; kesamaan pengelola tidak membentuk kebun. Janji Matogu menjadi kebun tersendiri, `KP-Ternak` masuk Kebun Kota Pinang. Definisi Kebun & Unit (§5), FR-LAP-07 (filter & rincian per unit), FR-LAP-08 (tab Excel per kebun), §10 butir 6 disunting di tempat. Harga satuan (K-07/BR-HRG-01/02) dan harga TBS (K-18/BR-PND-01) tidak berubah rumusannya, tetapi kini BN dan JM masing-masing punya angkanya sendiri. |
| 1.0 | 2026-12-04 | FR-PDO-02, FR-LAP-02: angka **yang ditransfer** (HO ke kebun) ditambahkan di antara pengajuan dan realisasi PDO pada Serapan vs PDO. |
| 1.0 | 2026-12-04 | NFR-12 baru: menu vertikal dapat disembunyikan/ditampilkan (tombol ☰, Ctrl/⌘ + B, diingat di peramban). |
| 1.0 | 2026-12-04 | NFR-11 baru: menu utama Overview (Dasbor, Anggaran Tahunan, Anggaran per Unit/Kebun, Anggaran & Realisasi) dan Penyusunan (Draft RKAP, Produksi & Pendapatan, Impor Excel, Persetujuan). FR-LAP-07: mode Presentasi layar penuh untuk tabel ringkasan per bulan. |
| 1.0 | 2026-12-04 | FR-LAP-08: rincian pos dikelompokkan per item biaya (unit di bawah item); mode Presentasi layar penuh dengan unit sebagai kolom (Rp, Rp/ha TM, Rp/kg TBS per unit), unit belum diisi tetap tampil kosong. |
| 1.0 | 2026-12-04 | FR-LAP-08: ekspor Excel per tab (Konsolidasi, kebun, unit) dan pos CAPEX per jenis unit; menu Anggaran Tahunan di bawah Dasbor. |
| 1.0 | 2026-12-04 | K-37: IS-16 ditutup — KPI potongan sortasi dan harga bersih dipakai (BR-STR-02); target potongan sortasi di asumsi tahunan (FR-DAT-09); data dari SP PKS di Aplikasi Panen (§10). |
| 1.0 | 2026-12-04 | K-36: IS-15 ditutup (unit ternak = `KP-Ternak`, BR-TRK-01); IS-17 ditutup (semua realisasi pendapatan dan beban bunga dari Mekari; §10). |
| 1.0 | 2026-12-04 | K-35 struktur pos anggaran OPEX/CAPEX: §3 ruang lingkup; istilah Pusat biaya, Pos anggaran, OPEX/CAPEX, Unit Ternak; BR-HIT-05; BR-HIT-06 HPP lapangan + COP kebun; BR-HIT-07 laba rugi tanpa CAPEX (TBM, bibitan, tanam ulang, investasi non-tanaman) dengan EBITDA konsolidasi; BR-STR-01/02 baru; BR-TRK-01 unit Ternak; FR-RKP-01, -12; FR-VAL-01; FR-RKP-15/16 baru (pendapatan lain-lain, investasi non-tanaman, beban bunga, unit Ternak, pos anggaran per kelompok); FR-LAP-01 kartu dasbor; FR-LAP-07 biaya dipisah OPEX/CAPEX; FR-LAP-08 halaman Anggaran Tahunan; IS-15–17. |
| 1.0 | 2026-12-02 | K-34: BN dan JM terpisah secara anggaran pendapatan, biaya, dan realisasinya — definisi Unit (§5) dan filter per unit di FR-LAP-07. |
| 1.0 | 2026-12-02 | IS-11 ditutup (K-33): pendapatan versi transfer per unit kebun dari akun pendapatan unit di Mekari (BN dan JM terpisah); §10 diperbarui. |
| 1.0 | 2026-12-02 | Disunting di tempat dari review kepatuhan kode (`issues/Review_Kepatuhan_Kode_2026-12-02.md`, K-28–K-32): §4 STAFF_KEUANGAN/PURCHASING melihat semua unit, ADMIN mengelola master kegiatan/bahan/satuan; BR-APR-03 status Dikembalikan; BR-FAS-01 (f) rata mulai–selesai untuk WBD; BR-PND-02 tutup/buka ulang periode; FR-DAT-03 fase manual, snapshot luas/pokok, tanpa ancak; FR-IMP-05/06 dan FR-IMP-08 baru (aturan impor & data non-biaya); FR-LAP-01 versi dasbor; IS-12 ditutup. |
| 1.0 | 2026-11-27 | **Baseline** atas instruksi pemilik produk (K-16). Isi = v0.2 ditambah K-27: templat gaji staf & biaya umum berlaku untuk semua kebun (FR-RKP-11). Dasar penyusunan SRS RKAP v1.0 dan SRS Penyempurnaan PDO v1.0. Perubahan berikutnya disunting di tempat dan dicatat di sini. |
| 0.2 | 2026-11-27 | IS-01 ditutup → aturan pagu BR-PGU-01–04 (K-13). IS-06 ditutup → JM unit anggaran terpisah dalam Kebun Binanga; entitas kebun dimiliki PDO (K-14). Definisi Kebun/Unit, FR-DAT-01, FR-PDO-04/05, §10 diperbarui. IS-02 ditutup → BR-APR-02 persetujuan paralel (K-15). Tanam ulang sebagai proyek berpindah lokasi (K-17): istilah, FR-RKP-10, IS-10. Harga TBS satu angka setahun per kebun (K-18): BR-PND-01, FR-DAT-09. Ditambah FR-LAP-07 laporan anggaran & realisasi per bulan (produksi, pendapatan, biaya) dengan filter kebun & HO. Sumber realisasi (K-19): FR-LAP-03, §10, IS-07, IS-11, IS-12. Mekanisme integrasi lewat MCP (K-20): §10, NFR-10; tumpang tindih data dasar dengan Aplikasi Panen: IS-13. K-21–K-23: MCP di AWS satu server (NFR-10); IS-13 & IS-07 ditutup → FR-DAT-02/03/06/08, §10; dua versi pendapatan BR-PND-02, FR-LAP-03/07. K-24: WBD tanam ulang — struktur awal dari PMO, dapat ditambah/dihapus, diimpor PMO dari RKAP: FR-RKP-10, FR-RKP-14, §10, IS-12. FR-RKP-01: kolom ton/ha, pendapatan, Rp/kg, HPP, dan Profit/Loss di daftar unit RKAP; BR-HIT-07 Profit/Loss baru; FR-LAP-01 urutan kartu dasbor; BR-HIT-06 HPP gabungan. K-26: templat gaji staf & biaya umum kebun — FR-RKP-11, BR-HIT-08 (nominal per bulan), BR-FAS-01 (e), FR-IMP-01, Lampiran A, IS-08, IS-14. K-25 / BR-HO-01: Head Office hanya biaya (FR-RKP-01, FR-LAP-07, BR-HIT-07). FR-LAP-07: kartu surplus/minus dengan anggaran, capaian, selisih & status; ringkasan per bulan dalam format arus kas (pendapatan, biaya, posisi cash bulan berjalan & kumulatif), bulan sebagai kolom berisi anggaran, realisasi, dan selisih. |
