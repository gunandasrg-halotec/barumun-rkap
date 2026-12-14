# Permintaan pembetulan workbook RKAP 2027 — satuan

> **TIDAK BERLAKU — jangan dikirim ke unit.** Pemilik produk memutuskan 14 Des 2026 bahwa ke-12 baris ini
> tidak diimpor dan diinput ulang oleh unit lewat form di aplikasi. Lihat `Runbook_S2-23_Impor_Data_Awal_2027.md`
> §3A. Dokumen ini dipertahankan sebagai catatan alasan teknis tiap baris.

**Untuk** : Unit KP, Unit BN, Unit JM · **Dari** : Pemilik produk Aplikasi RKAP
**Tanggal** : 2026-12-08 · **Diharapkan selesai** : bersama pengiriman templat X-04 (14–18 Des 2026)
**Acuan** : `ERR-IMP-03` · `BR-HRG-03` · rincian dan buktinya di
`handover/Runbook_S2-23_Impor_Data_Awal_2027.md` §6B

## Mengapa

Aplikasi RKAP mencocokkan satuan tiap baris dengan master satuan dan master bahan. Dua belas baris di
workbook 2027 memakai satuan yang tidak cocok, sehingga berkasnya tertahan dan belum dapat disimpan ke
aplikasi.

**Hampir semuanya hanya salah label, bukan salah hitung.** Sebelas dari dua belas baris tidak mengubah
total biaya sama sekali; satu baris (batu padas) perlu dipecah menjadi dua, dengan total yang tetap sama.
Tidak ada anggaran yang bertambah atau berkurang karena permintaan ini.

Nomor sel di bawah mengikuti berkas yang dikirim unit, kolom `Satuan` pada bagian **Kebutuhan** —
kolom inilah yang dibaca aplikasi sebagai satuan harga.

---

## Unit KP — 5 baris di 3 lembar

### 1. Batu padas: satuannya **M3**, ongkos angkut dipisah

Mulai RKAP 2027 satuan batu padas adalah **meter kubik (M3)**, dan ongkos angkut dibuat sebagai item
tersendiri. Baris bersatuan `Trip` menggabungkan harga batu padas dengan ongkos angkutnya menjadi satu
tarif, dan itu tidak dapat dipakai.

| Berkas | Lembar | Baris | Keadaan sekarang | Yang diminta |
| :--- | :--- | ---: | :--- | :--- |
| RKAP TM KP Tahun 2027 (2).xlsx | `, RKAP Pemel TM ` | 17 | `E17`/`I17` = **Trip**, `H17` = 48, `J17` = Rp1.300.000, `L17` = Rp62.400.000 | pecah menjadi dua baris |
| RKAP TBM III KP Tahun 2027 (1).xlsx | `, RKAP Pemel TBM III ` | 17 | `D17`/`H17` = **Trip**, `G17` = 2, `I17` = Rp1.300.000, `J17` = 2 rotasi, `K17` = Rp5.200.000 | pecah menjadi dua baris |

Bentuk yang diminta untuk tiap baris:

- **Baris bahan** — `Bahan : Batu Padas`, satuan **M3**, kuantitas dalam m³, tarif **Rp150.000/m³**
  (tarif yang sudah dipakai Binanga dan Janji Matogu).
- **Baris ongkos angkut** — item tersendiri di kelompok yang sama (*Pemeliharaan Jalan dan Parit*),
  dengan satuan dan tarif menurut cara unit menghitungnya.

Berapa m³ yang terkandung dalam 48 trip dan 2 trip hanya unit KP yang tahu. Rp1.300.000 ÷ Rp150.000 ≈
8,67 m³ **tidak boleh dipakai**, karena angka itu masih memuat ongkos angkut.

### 2. Round up dan Mantab: kolom satuan kebutuhan kosong

| Berkas | Lembar | Baris | Uraian | Yang diminta |
| :--- | :--- | ---: | :--- | :--- |
| RKAP TBM III KP Tahun 2027 (1).xlsx | `, RKAP Pemel TBM III ` | 41 | − Round up | isi `H41` dengan **Liter** |
| RKAP TBM III KP Tahun 2027 (1).xlsx | `, RKAP Pemel TBM III ` | 42 | − Mantab/Perekat | isi `H42` dengan **Liter** |

Tarif Rp60.000 dan Rp15.000 pada kedua baris itu memang harga per liter — sama dengan yang tersimpan di
aplikasi dari impor KP yang berhasil. Kolom satuannya saja yang belum terisi.

### 3. Minyak Gemuk: satuan **Kg**, dan tarif per kilogram

| Berkas | Lembar | Baris | Keadaan sekarang | Yang diminta |
| :--- | :--- | ---: | :--- | :--- |
| RKAP TM KP Tahun 2027 (2).xlsx | `RKAP Angkutan` | 43 | `D43` = **File**, `E43` = 1, `G43` = 20 Kg, `I43` = Rp2.100.000, `J43` = 2, `K43` = Rp4.200.000 | `D43` → **Kg**, lalu tulis ulang sebagai 20 Kg × **Rp105.000** × 2 rotasi |

Mengganti labelnya saja membuat barisnya tidak konsisten: tarifnya akan terbaca Rp2.100.000 **per
kilogram**. Totalnya tetap Rp4.200.000.

---

## Unit BN — 5 baris di 2 lembar

| Berkas | Lembar | Baris | Uraian | Keadaan sekarang | Yang diminta |
| :--- | :--- | ---: | :--- | :--- | :--- |
| RKAP TBM II BINANGA Tahun 2027.xlsx | `, RKAP Pemel TBM II` | 36 | − Round up | `I36` kosong | isi **Liter** |
| RKAP TBM II BINANGA Tahun 2027.xlsx | `, RKAP Pemel TBM II` | 37 | − Mantab | `I37` kosong | isi **Liter** |
| RKAP TBM II BINANGA Tahun 2027.xlsx | `, RKAP Pemel TBM II` | 39 | Premi Poding Semprot | `I39` = **Premi** | → **Orang** |
| RKAP TBM II BINANGA Tahun 2027.xlsx | `, RKAP Pemel TBM II` | 93 | Bahan : Decis | `I93` = **Kg** | → **Liter** (`E93` disamakan) |
| RKAP TM Binanga Tahun 2027.xlsx | `, RKAP Pemel TM ` | 33 | − Metsul | `I33` = **Liter** | → **Kg** |

Catatan atas dua di antaranya:

- **Premi Poding Semprot** (r39). `Premi` adalah upah, bukan satuan. Keterangan di barisnya sendiri
  menjelaskan angkanya: *"Prestasi ( 30.000 untuk 100 keft/orang )"*. 914,2 kep ÷ 100 kep per orang =
  **9,142 orang** × Rp30.000 × 2 rotasi = Rp548.520. Satuannya **Orang**; angkanya tidak berubah.
- **Decis** (r93) adalah cairan dan dinilai per liter — Rp290.000/liter, sama dengan harga yang tersimpan
  dari impor KP. **Metsul** (TM r33) sebaliknya: serbuk, dinilai per kilogram — Rp45.000/kg.

---

## Unit JM — 2 baris di 1 lembar

| Berkas | Lembar | Baris | Uraian | Keadaan sekarang | Yang diminta |
| :--- | :--- | ---: | :--- | :--- | :--- |
| RKAP TM JM Tahun 2027.xlsx | `, RKAP Pemel TM ` | 31 | − Metsul | `I31` = **Liter** | → **Kg** |
| RKAP TM JM Tahun 2027.xlsx | `, RKAP Pemel TM ` | 38 | Premi Poding | `I38` = **Premi** | → **Orang** |

Alasannya sama dengan Unit BN di atas: Metsul dinilai per kilogram, dan `Premi` adalah upah sehingga
satuannya **Orang** (947,25 kep ÷ 100 = 9,4725 orang × Rp30.000 × 2 = Rp568.350; angkanya tidak berubah).

---

## Yang **tidak** perlu diubah

Dua hal ini sudah diketahui dan sudah diputuskan pemilik produk. Mohon **jangan** diubah dalam putaran ini,
agar angka yang sudah disetujui tidak bergeser:

1. **Total Dolomit yang diketik tangan** — `L61` di TM Binanga dan `L59` di TM JM (Rp10.272.700).
   Aplikasi menghitung ulang dari kebutuhan × harga, dan selisihnya sudah disetujui apa adanya.
2. **Baris "Bahan : Dolomit" Rp147.500** di TM Binanga r63 dan TM JM r61, yang sebenarnya **Rock
   Phosphate**. Ini diselesaikan di layar Impor Excel aplikasi, bukan di workbook.

Bila unit ingin sekalian membetulkan nama baris Rock Phosphate di sumbernya untuk tahun-tahun berikutnya,
silakan — tetapi itu **di luar permintaan ini** dan sebaiknya dilakukan setelah impor 2027 tersimpan.

---

## Ringkasan

| Unit | Berkas | Baris | Mengubah total? |
| :--- | ---: | ---: | :--- |
| KP | 3 | 5 | tidak — baris batu padas dipecah dengan total tetap |
| BN | 2 | 5 | tidak |
| JM | 1 | 2 | tidak |
