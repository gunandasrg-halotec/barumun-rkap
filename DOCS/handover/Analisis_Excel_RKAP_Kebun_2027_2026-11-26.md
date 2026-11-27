# Analisis Excel RKAP Kebun 2027 — Bahan PRD

**Tanggal** : 2026-11-26 · **Sumber** : 11 workbook di `DOCS/data/` (disusun kebun untuk RKAP 2027)
**Ekstrak** : `data/rkap_excel_2027_baris_anggaran.csv` (673 baris anggaran dari 14 lembar biaya)
**Status** : Rujukan — bukan dokumen normatif.

## 1. Cakupan file yang diterima

| Unit | Produksi | Pemel. TM | Panen | Angkutan | TBM | Bibitan | Ternak |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| KP (Kota Pinang) | ✓ | ✓ | ✓ | ✓ | TBM II (5,45 ha), TBM III (31,68 ha) | ✓ (9.000 bibit) | ✓ (82 ekor) |
| BN (Binanga) | ✓ | ✓ | ✓ | ✓ | TBM II (30,83 ha) | — | — |
| JM (Janji Matogu) | ✓ | ✓ | ✓ | ✓ | — | — | — |
| SS, SS-RPL, HO | — | — | — | — | — | — | — |

Total biaya yang tertulis di Excel (pembulatan): **KP ± Rp 4,73 M**, **BN ± Rp 1,42 M**, **JM ± Rp 0,66 M**.

**Belum tercakup di Excel** (padahal masuk cakupan K-02): pendapatan (harga TBS — hanya muncul sebagai
pengali Rp 3.000/kg di satu sel bantu), gaji staf kebun (Asisten, KTU, Krani, Humas, Centeng — ada di PDO
kategori KARYAWAN), biaya umum (BUL), traksi/kendaraan selain truk TBS, investasi, tanam ulang (unit
SS-RPL), unit Sosa, dan Head Office. Pembayaran hutang dagang (PHD) juga tidak dianggarkan.

## 2. Struktur dokumen RKAP per unit (pola yang berulang)

1. **Areal Statemen** — per blok: tahun tanam, fase (TM / TBM / sisipan), luas (ha), jumlah pokok, pokok/ha;
   plus ancak panen (rotasi, mis. 6/7 atau 3/7) dan luas non-tanaman (kantor, perumahan, bibitan, jalan).
   Komposisi pokok di JM lebih rinci: produktif egrek/dodos, sisipan, jantan, mati.
2. **Peta Kebun** — gambar (tidak dianalisis).
3. **Produksi** — histori 3–4 tahun per bulan (kg, tandan, kg/ha, BJR kg/tandan, sebaran %, hari panen),
   estimasi sisa tahun berjalan, lalu **RKAP produksi**: target kg/ha × luas TM → kg setahun; dibagi per bulan
   memakai **sebaran % tahun sebelumnya**; tandan = kg ÷ BJR; hari panen dari kalender (hari kalender −
   Minggu − hari besar). Contoh KP: 3.527.000 kg (21.100 kg/ha, BJR 21,58, 298 hari efektif), ≈ 102% dari
   estimasi 2026. Lembar harian/mingguan panen (target harian, realisasi per ancak) adalah alat operasional.
4. **Lembar biaya** (Pemel. TM, Panen, Angkutan, Pemel. TBM, Bibitan, Ternak) — kolom seragam:
   `Regk (kelompok) | Uraian Pekerjaan | Satuan | Volume | Dosis | Kebutuhan (jumlah, satuan) | Tarif | Rotasi | Total Biaya | Keterangan`,
   diakhiri ringkasan Rp/kg, Rp/ha, atau Rp/pokok, Rp/ekor.
5. **HPP Rp/kg** (khusus TM) — (Pemel. TM + Panen + Angkutan) ÷ kg panen. KP Rp 999,55/kg; BN Rp 1.544,82;
   JM Rp 2.343,61.
6. **RKB (Rencana Kerja Bulanan)** — per jenis pekerjaan × blok × bulan (kolom Rencana / Realisasi). Inilah
   **dasar pembagian anggaran per bulan** (fasing). Untuk pupuk dicatat jenis pupuk, jumlah pokok, dosis/pokok,
   kg, dan sak per bulan.
7. **RKH (Rencana Kerja Harian)** — templat kosong per blok × tanggal (operasional, di luar RKAP tahunan).
8. **Rekomendasi pupuk PPKS** — dosis per blok per semester untuk beberapa skenario (pupuk tunggal /
   majemuk); masukan bagi baris pemupukan.

## 3. Katalog kegiatan (kelompok "Regk")

| Lembar | Kelompok yang muncul |
| :--- | :--- |
| Pemel. TM | Gaji (mandor pemeliharaan, BPJS, tunjangan, lembur, THR) · Pemeliharaan jalan & parit · Pemeliharaan tanaman (babat, semprot + bahan, alat) · Pemupukan SM I/SM II (upah + bahan) · Jangkos (serak, angkut) · Tunas pokok · Lain-lain (sampel tanah/daun, sensus) |
| Panen | Biaya panen (mandor, pemanen per tandan, premi brondolan, langsir, THR, natura, insentif) · Alat panen |
| Angkutan | Biaya angkutan panen (supir, premi, lembur, upah muat per kg, kawal, uang jalan, THR) · Pemeliharaan truk (ban, servis, suku cadang, surat, BBM) |
| Pemel. TBM | Gaji · Jalan & parit · Pemeliharaan tanaman (sisip, babat, piringan, semprot, mukuna, kastrasi) · Pemupukan per umur (16/20/24 bln) · Hama & penyakit · Jangkos · Lain-lain |
| Bibitan | Gaji · Pre-nursery · Persiapan main-nursery · HK pekerja · Pemupukan per umur minggu · Semprot · Merumput · Lain-lain (BBM & servis mesin air) |
| Ternak | Gaji (anak kandang, petugas) · Pemeliharaan ternak (vaksin, garam, molase, solid) · Lain-lain (kandang) |

Variasi satuan yang dipakai: Pokok, HK, Kg, Sak, Liter, Ha, Kep/Keft (kepala tangki semprot), Trip, Unit,
Pcs/Pc/Bh, Orang, Tandan, Polibag/Babybag, M3, Meter, Bulan, Jam mesin.

## 4. Model perhitungan yang tersirat (calon Level-2 K-05)

```
Kebutuhan   = Volume × Dosis ÷ Konversi        (mis. 19.186 pokok × 2 kg ÷ 50 kg/sak = 767,44 sak)
Total Biaya = Kebutuhan × Tarif × Rotasi       (Rotasi = frekuensi per tahun; 1 bila sekali)
Fasing      = Total dibagi ke bulan sesuai RKB (blok × bulan) atau rata 12 bulan untuk gaji/rutin
Biaya bersama (mandor, gaji) dialokasikan ke fase/blok menurut porsi luas (mis. 162,87 ÷ 200 ha)
```
Basis tarif yang berulang: HK Rp 65.000; UMK Rp 2.386.000 × 110%; harga bahan per sak/liter/kg.

## 5. Temuan kualitas data (alasan kuat memindahkan RKAP ke aplikasi)

1. **Rumus total tidak seragam** — sebagian `Volume×Tarif×Rotasi`, sebagian `Kebutuhan×Tarif×Rotasi`,
   `Dosis×Tarif×Rotasi`, atau tanpa rotasi. Contoh salah hitung TM KP: Gramoxone dan Roundup memakai
   `Dosis (80) × Tarif × Rotasi` = Rp 9,6 jt masing-masing, padahal kebutuhannya 194,12 L dan 102,33 L
   (seharusnya ± Rp 23,3 jt dan ± Rp 12,3 jt).
2. **Harga bahan yang sama berbeda antar file** — Urea Rp 472.500 vs 615.000/sak; Borate 1.125.000 vs
   1.325.000; MOP 430.000 vs 475.000; Dolomit 34.500 / 43.000 / 147.500; Batu padas per trip vs per m3.
   → perlu **daftar harga satuan** tunggal per tahun anggaran.
3. **Salin-tempel antar unit** — file TM JM memakai luas Binanga (31,31 / 29,34 ha) di lembar HPP dan nilai
   Gaji yang identik dengan Binanga, padahal luas TM JM 31,92 ha.
4. Judul tahun di lembar Areal Statemen KP masih "2026"; jumlah pokok di lembar yang sama berbeda antar file
   (19.412 vs 19.186); referensi rusak (`#REF!`) di lembar mingguan JM; label "TON/HA" berisi kg/ha.
5. Satuan ditulis bebas (Pkk/Pokok, Pc/Pcs/Bh, Ltr/Liter, Ha/Hektar).

## 6. Implikasi ke desain (usulan untuk PRD)

- **Master yang dibutuhkan RKAP** (milik siapa ditetapkan di PRD/SRS sesuai K-01): blok & areal statemen per
  tahun (tahun tanam, fase, luas, pokok), kegiatan/aktivitas per fase, satuan + konversi, daftar harga satuan
  (upah HK, UMK, bahan), dosis/norma, kalender hari kerja.
- **Hirarki anggaran**: Unit → Fase/Pusat biaya (TM, TBM-n, Bibitan, Ternak, Traksi, Umum, Investasi, HO)
  → Kelompok kegiatan → Baris rincian (perhitungan Level 2) → fasing 12 bulan.
- **Pemetaan ke PDO (K-03)**: satu kegiatan RKAP biasanya pecah ke beberapa sub-kategori PDO (upah →
  PEMELIHARAAN/BHL; bahan → PEMBELIAN BAHAN/BARANG; BBM → BBM; truk → TRAKSI/UJV). Setiap baris RKAP perlu
  menunjuk **satu sub-kategori PDO** agar serapan bisa dihitung; perapian sub-kategori PDO (K-04) dirancang
  supaya pemetaan ini bersih.
- **Produksi & pendapatan**: target kg per blok/fase, sebaran bulanan, BJR, hari panen; pendapatan = kg ×
  harga TBS asumsi (input HO). HPP otomatis dari biaya TM + panen + angkutan.
- **Impor Excel** sebagai jalan migrasi RKAP 2027 yang sudah disusun kebun (dengan validasi rumus §5).
