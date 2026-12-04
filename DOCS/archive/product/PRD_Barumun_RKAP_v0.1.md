# PRD — Aplikasi RKAP PT Barumun Palma Nauli

| | |
| :--- | :--- |
| **Versi** | 0.1 (DRAF — untuk ditinjau) |
| **Tanggal** | 2026-11-26 |
| **Pemilik dokumen** | Arsitek / BA — PT Halotec Indonesia |
| **Pemilik produk (klien)** | PT Barumun Palma Nauli |
| **Dasar** | `decisions/Catatan_Keputusan_Arah_Produk_RKAP.md` (K-01 s.d. K-12), `handover/Konteks_Aplikasi_PDO_untuk_RKAP_2026-11-26.md`, `handover/Analisis_Excel_RKAP_Kebun_2027_2026-11-26.md` |
| **Dokumen turunan** | Mockup (`design/mockup/`), SRS RKAP, SRS Penyempurnaan PDO — semua belum terbit |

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
| RKAP tersusun dengan perhitungan yang seragam dan dapat ditelusuri | 100% baris anggaran dihitung dengan rumus baku (BR-HIT-01); setiap nominal dapat dibuka rinciannya |
| Satu versi RKAP yang sah per tahun, dengan jejak persetujuan | RKAP berstatus *Disahkan* oleh Direktur Operasional dan Direktur Keuangan; riwayat persetujuan tersimpan |
| Pengajuan PDO terkendali oleh anggaran | Setiap pengajuan PDO menampilkan sisa anggaran sub-kategori; pelampauan tercatat dan butuh justifikasi |
| Pemantauan serapan anggaran dan produksi | Laporan anggaran vs pengajuan vs realisasi per unit/sub-kategori/bulan tersedia tanpa olah ulang di Excel |
| Migrasi tanpa salah input | RKAP 2027 masuk lewat impor Excel; selisih hasil hitung ulang vs Excel dilaporkan per baris |

## 3. Ruang lingkup

**Termasuk (K-02):**
- Data dasar anggaran: kebun & lokasi, blok dan areal statemen per tahun, kegiatan, bahan, satuan, harga
  satuan per kebun, norma/dosis, kalender hari kerja.
- RKAP produksi TBS dan pendapatan.
- RKAP biaya: pemeliharaan TM, pemeliharaan TBM, bibitan, panen, angkutan, ternak, traksi, gaji staf &
  karyawan kebun, biaya umum.
- RKAP investasi dan tanam ulang (unit SS-RPL dan kebun lain bila ada).
- RKAP Head Office.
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
| `MANAJER_KEUANGAN` | **Penyusun.** Menetapkan harga satuan & asumsi (harga TBS, UMK, HK), melengkapi biaya umum, HO, investasi; mengonsolidasi dan mengajukan RKAP |
| `DIREKTUR_OPERASIONAL` *(baru)* | **Penyetuju** RKAP |
| `DIREKTUR_KEUANGAN` | **Penyetuju** RKAP |
| `ADMIN` | Mengelola data dasar (kebun-lokasi, satuan, templat impor) dan pengaturan |
| `ASISTEN_KEBUN`, `KERANI`, `STAFF_KEUANGAN`, `STAFF_PURCHASING` | Melihat RKAP dan serapan unitnya (hanya baca), sesuai cakupan unit di PDO |

## 5. Konsep dan istilah

| Istilah | Arti |
| :--- | :--- |
| **Tahun anggaran** | Periode RKAP (Januari–Desember). Satu tahun anggaran punya satu RKAP sah yang berlaku pada satu waktu. |
| **Kebun** | Kelompok pengelolaan yang memakai satu daftar harga satuan. Kota Pinang = {KP}; Binanga = {BN, JM}; Sosa = {SS, SS-RPL}; Head Office = {HO} (K-08). |
| **Unit/Lokasi** | Unit kebun milik PDO (`plantation_units`). Anggaran dan pengendalian PDO tetap per unit. |
| **Blok** | Petak tanaman dalam unit: kode blok, tahun tanam, luas (ha), jumlah pokok, komposisi pokok. |
| **Areal statemen** | Potret blok per tahun anggaran beserta fase tanaman dan luas non-tanaman. |
| **Fase** | TM (tanaman menghasilkan), TBM I/II/III, Bibitan (PN/MN), Tanam Ulang, non-tanaman. |
| **Pusat biaya** | Pengelompokan anggaran dalam unit: Pemeliharaan TM, Pemeliharaan TBM-n, Bibitan, Panen, Angkutan, Traksi, Ternak, Gaji Staf & Karyawan, Biaya Umum, Investasi/Tanam Ulang, Head Office. |
| **Kelompok kegiatan** | Bagian dalam pusat biaya, mis. Pemupukan SM I, Pemeliharaan Jalan & Parit, Alat Panen. |
| **Baris rincian** | Satu baris perhitungan (Level 2 — K-05): uraian, satuan, volume, dosis, konversi, rotasi, tarif → total. |
| **Fasing** | Pembagian total baris ke 12 bulan. |
| **RKB** | Rencana Kerja Bulanan: volume kegiatan per blok per bulan; dasar fasing. |
| **Sub-kategori PDO** | `expense_subcategories` di PDO. Setiap baris rincian dipetakan ke satu sub-kategori PDO — level pengendalian (K-03). |
| **Pagu** | Anggaran sub-kategori PDO per unit per bulan yang dipakai PDO untuk pengecekan. |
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
(bibitan), Rp/ekor (ternak), dan Rp/kg TBS (TM, panen, angkutan).

**BR-HIT-06 — HPP.** HPP Rp/kg TBS per unit = (Pemeliharaan TM + Panen + Angkutan) ÷ kg produksi RKAP unit.

**BR-PRD-01 — Produksi.** Kg setahun = target kg/ha × luas TM (per blok bila tersedia, atau per unit).
Tandan = kg ÷ BJR. Kg per bulan = kg setahun × sebaran bulanan (%), sebaran default dari realisasi tahun
sebelumnya dan dapat diubah. Total sebaran wajib 100%.

**BR-PRD-02 — Hari kerja.** Hari panen efektif per bulan = hari kalender − hari Minggu − hari libur yang
ditetapkan di kalender kerja tahun anggaran.

**BR-PND-01 — Pendapatan.** Pendapatan TBS per bulan = kg produksi bulan × asumsi harga TBS Rp/kg bulan itu.
Asumsi harga ditetapkan Manajer Keuangan per tahun anggaran (boleh berbeda per bulan dan per kebun).

**BR-FAS-01 — Fasing.** Total baris dibagi ke bulan dengan salah satu metode: (a) **mengikuti RKB** kegiatan —
proporsi volume per bulan; (b) **rata 12 bulan**; (c) **bulan tertentu** (mis. THR di satu bulan); (d)
**mengikuti produksi** — proporsi kg bulanan (untuk upah panen, muat, angkutan). Total fasing wajib sama
dengan total baris.

## 7. Harga satuan dan norma

**BR-HRG-01 — Daftar harga per kebun per tahun.** Harga satuan (upah HK, UMK, bahan, alat, BBM, jasa) disimpan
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
**BR-APR-02** — RKAP disahkan setelah **kedua** direktur menyetujui. Urutan persetujuan menjadi isu terbuka
IS-02 (usulan: paralel, seperti tahap manajer di PDO).
**BR-APR-03** — Penolakan oleh salah satu direktur mengembalikan RKAP ke `Draf` dengan alasan wajib; persetujuan
yang sudah diberikan gugur.
**BR-APR-04** — Pengguna tidak dapat menyetujui RKAP yang ia ajukan sendiri.
**BR-APR-05** — RKAP yang `Disahkan` terkunci; perubahan hanya lewat revisi.
**BR-REV-01** — Revisi menyalin versi berlaku menjadi draf baru (R1, R2, …), menyimpan alasan revisi, dan
melalui alur persetujuan yang sama. Selama revisi diproses, versi lama tetap berlaku untuk PDO.
**BR-REV-02** — Laporan perbandingan versi (sebelum vs sesudah revisi) tersedia per baris, kelompok, pusat
biaya, dan sub-kategori PDO.

## 9. Kebutuhan fungsional

### 9.1 Data dasar (milik RKAP — K-09)

| Kode | Kebutuhan |
| :--- | :--- |
| FR-DAT-01 | Mengelola **kebun** dan anggota unitnya (unit diambil dari PDO, tidak dibuat di RKAP). |
| FR-DAT-02 | Mengelola **blok** per unit: kode, tahun tanam, luas, jumlah pokok, komposisi pokok (produktif egrek/dodos, sisipan, jantan, mati), ancak panen. |
| FR-DAT-03 | Membuat **areal statemen** per tahun anggaran: fase tiap blok, luas, pokok, luas non-tanaman (kantor, perumahan, bibitan, jalan); dapat disalin dari tahun sebelumnya. |
| FR-DAT-04 | Mengelola **master kegiatan** per pusat biaya (kode, nama, satuan basis, sub-kategori PDO default). |
| FR-DAT-05 | Mengelola **master bahan/alat** (kode, nama, satuan, isi kemasan, jenis: pupuk/herbisida/insektisida/BBM/suku cadang/…), dan **satuan** baku beserta sinonim untuk impor (Pkk = Pokok, Pc = Pcs = Bh, Ltr = Liter). |
| FR-DAT-06 | Mengelola **daftar harga satuan** per kebun per tahun (BR-HRG-01), termasuk upah HK, UMK, persentase kenaikan, harga bahan. |
| FR-DAT-07 | Mengelola **norma & dosis**: rekomendasi pupuk per blok per semester, norma kerja. |
| FR-DAT-08 | Mengelola **kalender kerja** per tahun: hari libur nasional & perusahaan; menghitung hari efektif per bulan (BR-PRD-02). |
| FR-DAT-09 | Mengelola **asumsi tahunan**: harga TBS Rp/kg per bulan per kebun, kenaikan upah, dsb. |

### 9.2 Impor Excel (K-11)

| Kode | Kebutuhan |
| :--- | :--- |
| FR-IMP-01 | Menyediakan **templat Excel baku** per jenis RKAP (Areal Statemen, Produksi, Pemel. TM, Pemel. TBM, Bibitan, Panen, Angkutan, Traksi, Ternak, Gaji & Umum, Investasi/Tanam Ulang, HO, RKB) dengan kolom sesuai BR-HIT-01. |
| FR-IMP-02 | Mengimpor **format Excel kebun yang sudah ada** (RKAP 2027, `data/*.xlsx`) untuk migrasi, dengan pemetaan kolom Regk/Uraian/Satuan/Volume/Dosis/Kebutuhan/Tarif/Rotasi/Total. |
| FR-IMP-03 | **Validasi**: struktur & kolom wajib, satuan dikenal, bahan cocok ke master (BR-HRG-03), sub-kategori PDO terisi, fasing 100%. |
| FR-IMP-04 | **Hitung ulang** setiap baris dengan BR-HIT-01 dan menampilkan selisih terhadap angka Excel per baris dan per kelompok. |
| FR-IMP-05 | **Penyeragaman harga** per kebun (BR-HRG-02) dengan daftar perubahan harga yang diterapkan. |
| FR-IMP-06 | **Pratinjau** sebelum simpan: ringkasan per pusat biaya, daftar galat (memblokir) dan peringatan (perlu konfirmasi). Penyusun dapat membetulkan pemetaan di layar atau mengunggah ulang. |
| FR-IMP-07 | Menyimpan **berkas sumber** dan log impor (siapa, kapan, versi, hasil validasi) untuk jejak audit. |

### 9.3 Penyusunan RKAP

| Kode | Kebutuhan |
| :--- | :--- |
| FR-RKP-01 | Membuka tahun anggaran dan membuat RKAP draf per unit, kosong atau disalin dari RKAP tahun lalu. |
| FR-RKP-02 | **Tampilan Level 1 (nominal)**: pohon Unit → Pusat biaya → Kelompok kegiatan dengan total setahun dan 12 bulan. |
| FR-RKP-03 | **Tampilan Level 2 (rincian)**: dari nominal mana pun dapat dibuka baris rinciannya beserta rumus (volume × dosis ÷ konversi × rotasi × tarif × alokasi) dan sumber tiap angka (areal statemen, harga satuan, norma, input manual). |
| FR-RKP-04 | Menambah/mengubah/menghapus baris rincian di layar (selain lewat impor), dengan perhitungan otomatis BR-HIT-01. |
| FR-RKP-05 | Memetakan setiap baris ke **satu sub-kategori PDO** (default dari master kegiatan/bahan). |
| FR-RKP-06 | Mengatur **fasing** baris (BR-FAS-01) dan melihat hasil per bulan. |
| FR-RKP-07 | **RKB**: volume kegiatan per blok per bulan (rencana); menjadi sumber fasing metode (a). Kolom realisasi RKB diisi dari aplikasi panen & perawatan bila integrasi tersedia (IS-07). |
| FR-RKP-08 | **RKAP Produksi** per unit: histori realisasi (impor), target kg/ha, BJR, sebaran bulanan, kg & tandan per bulan, hari panen (BR-PRD-01/02). |
| FR-RKP-09 | **Pendapatan** dihitung otomatis (BR-PND-01). |
| FR-RKP-10 | **Investasi & tanam ulang**: baris kegiatan per areal tanam ulang (luas, tahap: persiapan lahan, tanam, kacangan, pembibitan, pemeliharaan TBM 0), ditandai sebagai belanja modal. |
| FR-RKP-11 | **Head Office & biaya umum/gaji staf**: pusat biaya dengan baris gaji per jabatan (jumlah orang × gaji × 12 + THR + tunjangan) dan biaya umum. |
| FR-RKP-12 | **Ringkasan otomatis**: Rp/ha, Rp/pokok, Rp/ekor, Rp/kg, HPP (BR-HIT-05/06). |
| FR-RKP-13 | Catatan/komentar per baris dan per kelompok selama penyusunan dan peninjauan. |

### 9.4 Validasi

| Kode | Kebutuhan |
| :--- | :--- |
| FR-VAL-01 | Unit dinyatakan *siap* bila: areal statemen terisi, semua baris punya sub-kategori PDO, fasing = total, tidak ada galat impor tersisa, produksi (untuk unit ber-TM) terisi. |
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
| FR-PDO-02 | RKAP membaca **pengajuan dan realisasi PDO** per unit × sub-kategori × bulan lewat API PDO (tidak menyalin tabel PDO — K-01). |
| FR-PDO-03 | PDO menampilkan anggaran, terpakai, dan sisa per sub-kategori pada form PDO dan PDO Tambahan, serta menandai baris yang melampaui. *(dikerjakan di PDO — SRS Penyempurnaan PDO)* |
| FR-PDO-04 | Perlakuan pelampauan dan basis waktu pengecekan mengikuti keputusan IS-01. *(dikerjakan di PDO)* |
| FR-PDO-05 | Item PDO yang sub-kategorinya tidak dianggarkan untuk unit itu ditandai "di luar RKAP". |

### 9.7 Laporan & dasbor

| Kode | Kebutuhan |
| :--- | :--- |
| FR-LAP-01 | Dasbor RKAP: total biaya, pendapatan, produksi, HPP per kebun/unit; status penyusunan & persetujuan per unit. |
| FR-LAP-02 | **Anggaran vs pengajuan vs realisasi PDO** per unit × sub-kategori × bulan dan kumulatif (serapan %). |
| FR-LAP-03 | **Produksi RKAP vs realisasi** per unit per bulan (sumber realisasi: IS-07). |
| FR-LAP-04 | Cetak/ekspor RKAP per unit dalam susunan lembar yang dikenal kebun (Areal Statemen, Produksi, Pemel. TM, Panen, Angkutan, HPP, RKB) — Excel & PDF. |
| FR-LAP-05 | Rekap konsolidasi perusahaan per pusat biaya dan per kategori/sub-kategori PDO. |
| FR-LAP-06 | Perbandingan versi (BR-REV-02) dan perbandingan dengan tahun lalu. |

## 10. Integrasi dan kepemilikan data (K-01)

| Data | Pemilik | Cara RKAP memperoleh |
| :--- | :--- | :--- |
| Pengguna, peran, login | PDO | Autentikasi lewat PDO (token PDO); daftar peran dari API PDO |
| Unit kebun | PDO | API PDO `plantation-units` (sudah ada) |
| Kategori, sub-kategori, item biaya | PDO | API PDO master biaya (sudah ada; perapian — SRS Penyempurnaan PDO) |
| Pengajuan & realisasi per sub-kategori | PDO | **Endpoint baru** agregat — SRS Penyempurnaan PDO |
| Kebun-lokasi, blok, areal statemen, kegiatan, bahan, satuan, harga, norma, kalender, asumsi, RKAP, RKB | RKAP | — |
| Pagu anggaran | RKAP | PDO memanggil layanan pagu RKAP (FR-PDO-01) |
| RKH, realisasi kerja harian, realisasi panen | Aplikasi panen & perawatan (AppSheet) | Integrasi menyusul (IS-07) |
| Komponen upah | Payroll | Tidak dipakai di versi awal |

**Perubahan yang dibutuhkan di PDO** (ditulis rinci di SRS Penyempurnaan PDO):
1. Peran `DIREKTUR_OPERASIONAL`.
2. Perapian master biaya agar sub-kategori dapat dipetakan bersih ke kegiatan RKAP (K-04) — lihat Lampiran A.
3. Endpoint agregat pengajuan & realisasi per unit × sub-kategori × bulan.
4. Mekanisme autentikasi lintas aplikasi (token untuk aplikasi RKAP).
5. Pengecekan pagu di form PDO / PDO Tambahan dan tampilan sisa anggaran (FR-PDO-03/04/05).

## 11. Kebutuhan non-fungsional

| Kode | Kebutuhan |
| :--- | :--- |
| NFR-01 | Aplikasi web terpisah dengan repositori sendiri (K-01); tumpukan teknologi mengikuti PDO (Laravel, React + TypeScript, PostgreSQL) agar tim dan infrastruktur sama — ditetapkan di SRS. |
| NFR-02 | Bahasa antarmuka Indonesia; format angka Indonesia (titik ribuan, koma desimal); mata uang Rupiah tanpa desimal pada tampilan. |
| NFR-03 | Hak akses per peran dan per unit konsisten dengan PDO (pengguna terikat unit hanya melihat unitnya). |
| NFR-04 | Jejak audit untuk setiap perubahan data dasar, baris anggaran, impor, dan persetujuan. |
| NFR-05 | Perhitungan identik di antarmuka, laporan, ekspor, dan layanan pagu (satu mesin hitung). |
| NFR-06 | Layanan pagu menjawab < 500 ms per permintaan agar tidak memperlambat form PDO; bila RKAP tidak dapat dihubungi, PDO tetap berjalan dan menandai "anggaran tidak tersedia". |
| NFR-07 | Impor RKAP satu unit (± 700 baris) selesai < 30 detik. |
| NFR-08 | Tampilan nyaman di laptop; tampilan baca di tablet. |
| NFR-09 | **Keselarasan dokumen–kode**: setiap perubahan perilaku dimulai dari `issues/` → revisi PRD/Mockup/SRS → kode; kode merujuk kode FR/BR yang diimplementasikan. |

## 12. Isu terbuka

| Kode | Isu | Usulan awal |
| :--- | :--- | :--- |
| IS-01 | Pengecekan PDO terhadap pagu: memblokir atau peringatan? Basis waktu: per bulan, kumulatif s.d. bulan berjalan, atau setahun? | Basis **kumulatif s.d. bulan pengajuan** per sub-kategori; **peringatan + justifikasi wajib** yang terlihat di setiap tahap approval PDO; pelampauan di atas sisa pagu setahun **diblokir** kecuali ada revisi RKAP. |
| IS-02 | Urutan persetujuan dua direktur | Paralel; disahkan setelah keduanya setuju. |
| IS-03 | Pembagian kerja dua penyusun (Manajer Kebun & Manajer Keuangan) — apakah Asisten Kebun ikut mengisi draf unitnya? | Seperti tabel §4; Asisten Kebun boleh mengisi draf unitnya bila diizinkan Manajer Kebun. |
| IS-04 | Apakah anggaran per **blok** (bukan hanya per unit) dibutuhkan untuk laporan biaya per blok? | Versi awal: volume per blok di RKB, nominal per unit/pusat biaya. |
| IS-05 | Kebutuhan bahan dibulatkan ke kemasan utuh (sak/jerigen)? | Tidak dibulatkan pada anggaran; pembulatan untuk pengadaan di luar cakupan. |
| IS-06 | Pemetaan Kebun → Unit (Binanga = BN + JM, Sosa = SS + SS-RPL) disimpan di RKAP, atau memakai `linked_unit_id` PDO? `linked_unit_id` di PDO juga memperluas akses pengguna, sehingga menautkan JM ke BN akan membuat Kerani BN melihat PDO JM. | Disimpan di RKAP (data pengelompokan harga, bukan data PDO). |
| IS-07 | Sumber realisasi produksi dan realisasi RKB (aplikasi AppSheet) dan bentuk integrasinya | Versi awal: impor berkala dari ekspor AppSheet; integrasi API menyusul. |
| IS-08 | Templat Excel untuk bagian yang belum ada (pendapatan, gaji staf, umum, traksi, investasi, Sosa, SS-RPL, HO) (K-12) | Disusun bersama mockup; divalidasi tim keuangan Barumun. |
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
| Gaji staf | Asisten, KTU, Krani, Humas, Centeng | KARYAWAN › ASISTEN / KTU / KRANI / HUMAS / CENTENG |
| Biaya umum | Bantuan, keamanan, pemeliharaan kantor/rumah, rapat | BIAYA UMUM › (sub-kategori sesuai) |

## Riwayat dokumen

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 0.1 | 2026-11-26 | Draf pertama dari keputusan K-01–K-12, kode PDO, dan Excel RKAP kebun 2027. |
