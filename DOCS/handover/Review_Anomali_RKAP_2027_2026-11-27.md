# Review Anomali & Kesalahan Rumus — RKAP 2027 (KP, BN, JM)

Tanggal review: 2026-11-27 (revisi 1) · Sumber: 12 berkas Excel di `data/` (diterima 2026-11-26) · Peninjau: Claude (analis bisnis/keuangan)

Aturan uji yang dipakai:
1. Harga bahan boleh beda antar kebun, tetapi **dalam satu kebun bahan yang sama harus satu harga**.
2. **Rumus kebutuhan bahan harus sama** untuk semua kebun (KP, BN, JM).
3. JM dikelola tim BN, tetapi RKAP-nya terpisah → biaya bersama harus dialokasikan, tidak boleh dibebankan penuh dua kali.

Notasi lokasi: `Nama file › Nama sheet › Sel`. "Dampak" = selisih terhadap angka di berkas (**+** = anggaran kurang / harus ditambah, **−** = anggaran lebih / harus dikurangi).

---

## 1. Ringkasan prioritas

| # | Temuan (bahasa sederhana) | Kebun | Dampak kira-kira |
|---|---|---|---|
| 1 | **Biaya pupuk bibitan Main Nursery hampir nol.** Dosis sudah ditulis dalam kg (0,002 kg = 2 gram per bibit), tetapi rumus masih membaginya lagi dengan 1.000. Hasilnya kebutuhan pupuk 9.000 bibit hanya beberapa ons dan biayanya cuma Rp73.767 untuk setahun. | KP Bibitan | **+Rp27,8 jt** |
| 2 | **Premi brondolan terhitung jauh lebih kecil.** Rumus mengalikan jumlah orang dua kali tetapi lupa mengalikan 12 bulan, sehingga yang dianggarkan kira-kira hanya sepertiga dari seharusnya. | KP TM (Panen) | **+Rp54,1 jt** |
| 3 | **Biaya racun (herbisida) terhitung terlalu kecil.** Biaya dihitung dari angka dosis per kep (misal 80 ml), bukan dari total liter yang dibutuhkan (194 liter). Jadi yang dibeli seolah-olah hanya 80 liter. | KP TM (Pemel) | **+Rp17,4 jt** |
| 4 | **Babat gawangan TBM hanya Rp750.000 untuk seluruh areal.** Rumus lupa mengalikan luas (Ha), sehingga biaya yang muncul sama dengan biaya untuk 1 Ha saja. | KP TBM II & TBM III | **+Rp26,3 jt** |
| 5 | **Harga Urea di KP ada dua.** TM memakai Rp472.500/sak, TBM II dan TBM III memakai Rp615.000/sak, padahal bahannya sama di kebun yang sama. | KP | ±Rp46,6 jt (bila diseragamkan ke 472.500) |
| 6 | **Gaji satu mandor tim BN dibayar 1,5 kali.** Gaji mandor dibagi ke BN TM, BN TBM, dan JM, tetapi pembaginya hanya luas BN (62,14 Ha), dan JM menyalin porsi BN. Totalnya menjadi 150% dari gaji setahun. | BN & JM | **−Rp14,1 jt** |
| 7 | **Rencana produksi bulanan JM tidak sama dengan target tahunan.** Mulai April, rumus tiap bulan mengambil persentase bulan yang salah (April memakai % Januari, dst.). Jumlah 12 bulan hanya 231.728 kg, padahal targetnya 282.000 kg. | JM Produksi | kurang 50.272 kg (17,8%) |
| 8 | **Ada biaya yang diketik manual, bukan rumus.** Dolomit SM II dan Rock Phosphate SM II di BN dan JM sama-sama diisi 10.272.700, tidak sesuai kebutuhan × harga. Baris RP juga salah diberi nama "Dolomit". | BN & JM | BN −3,4 jt; JM −5,4 jt |
| 9 | **Cara menghitung kebutuhan bahan berbeda di tiap kebun.** Contoh: 1 kep semprot lalang dihitung untuk 10, 15, 25, atau 30 pokok tergantung berkas. Angka kebutuhan jadi tidak bisa dibandingkan antar kebun. | Semua | melanggar aturan #2 |

---

## 2. Kesalahan rumus

### 2.1 KP — RKAP TM (`RKAP TM KP Tahun 2027 (2).xlsx › , RKAP Pemel TM`)
| Sel | Masalah (bahasa sederhana) | Seharusnya | Dampak |
|---|---|---|---|
| L34 Gramoxon | Biaya dihitung dari dosis 80 ml per kep, bukan dari total kebutuhan 194 liter. Yang dianggarkan seolah-olah hanya 80 liter. | `=H34*J34*K34` → 23,29 jt (tertulis 9,60 jt) | +13,69 jt |
| L35 Mantab | Sama seperti di atas: memakai dosis 12 ml, bukan kebutuhan 29 liter. | `=H35*J35*K35` → 0,87 jt | +0,51 jt |
| L36 Metsulindo | Sama: memakai dosis 4 gram, bukan kebutuhan 9,7 kg. | `=H36*J36*K36` → 0,87 jt | +0,51 jt |
| L40 Roundup | Sama: memakai dosis 80 ml, bukan kebutuhan 102 liter. | `=H40*J40*K40` → 12,28 jt | +2,68 jt |
| F69 Borate | Kebutuhan borate dihitung dari kg **Urea**, bukan dari jumlah pokok. Hasilnya kebetulan benar karena dosis urea 1 kg/pokok, tetapi akan salah bila dosis urea diubah. | `=F66*G69` (pokok × dosis) | 0 sekarang, rawan salah |
| H42 Premi Poding | Jumlah premi diketik manual 37 dan hanya 1 rotasi; BN dan JM menghitungnya dari jumlah kep ÷ 100 × 2 rotasi. | samakan rumus | – |
| H97 Sensus Pokok | Kolom HK diisi luas (162,87) dan tarifnya Rp15.000, bukan tarif HK Rp65.000. Satuannya tercampur. | samakan dengan BN/JM (Ha ÷ 2 = HK × Rp65.000) | – |
| L101; HPP F8; Panen H11; Angkutan E16, G13, G19 | Angka produksi diambil dari **file lain** (`[1]Produksi 27`). Bila file itu tidak ikut dibuka atau dipindah, angka bisa kosong atau rusak. | tempel nilai atau satukan sheet produksi | risiko |

### 2.2 KP — RKAP Panen (`RKAP TM KP Tahun 2027 (2).xlsx › RKAP Panen`)
| Sel | Masalah (bahasa sederhana) | Seharusnya | Dampak |
|---|---|---|---|
| L12 Premi Brondolan | H12 sudah berisi HK sebulan (4 orang × 26 hari = 104 HK), tetapi rumus mengalikan 4 orang lagi dan tidak mengalikan 12 bulan. Hasilnya hanya 27,04 jt. | `=H12*J12*K12` → 81,12 jt | +54,08 jt |

Perlu dikonfirmasi dulu apakah memang 4 orang bekerja penuh setiap hari untuk brondolan.

### 2.3 KP — TBM II & TBM III
| Lokasi | Masalah (bahasa sederhana) | Dampak |
|---|---|---|
| `RKAP TBM II KP Tahun 2027 (3).xlsx › , RKAP Pemel TBM II › L26` Babat | Rumus hanya tarif × rotasi; luas 5,45 Ha tidak ikut dikalikan. | seharusnya 4,09 jt (+3,34 jt) |
| `RKAP TBM III KP Tahun 2027 (1).xlsx › , RKAP Pemel TBM III › K29` Babat | Sama: luas 31,68 Ha tidak ikut dikalikan. | seharusnya 23,76 jt (+23,01 jt) |
| `RKAP TBM II … › L95` Hektar | Biaya per Ha dibagi 31,68 Ha (luas TBM III), padahal luas TBM II hanya 5,45 Ha. Rp/Ha tampak 3,7 jt, padahal sebenarnya ±21,5 jt. | koreksi pembagi |
| TBM II L30 vs L32:L34 (TBM III sama) | Upah semprot anak kayu dianggarkan 3 rotasi, tetapi bahannya hanya 2 rotasi. Ada satu rotasi tanpa racun. | samakan rotasi |
| TBM II & III, sheet RKB (semprot lalang) | Rencana kerja bulanan menjadwalkan 3 rotasi, tetapi biaya RKAP hanya 2 rotasi. | sinkronkan |
| TBM II, judul | Tertulis "Tahun Tanam 2024", padahal Areal Statemen menyebut blok IV-A **TT 2025**. | perbaiki label |
| TBM III, kolom pokok | Pakai 4.549 pokok, padahal Areal Statemen 4.530 pokok. | samakan |

### 2.4 KP — Bibitan (`RKAP BIBITAN KP Tahun 2027 (2).xlsx › RKAP BIBITAN`)
| Sel | Masalah (bahasa sederhana) | Dampak |
|---|---|---|
| H34:H63 pupuk MN | Dosis sudah dalam kg (0,002 kg = 2 gram), tetapi rumus membagi 1.000 lagi. Kebutuhan pupuk jadi 1.000 kali lebih kecil, totalnya hanya Rp73.767. | ±+27,8 jt (NPK 15-15 1,98 jt; NPK 12-12 18,71 jt; Kieserit ±7,14 jt) |
| G56:G63 Kieserit | Dosis diisi 0,075 kg (75 gram), padahal sheet Dosis Pupuk Bibitan MN menulis **7,5 gram**. Salah satu digit. | koreksi dosis |
| J52:J63 Kieserit | Harga kieserit sama persis dengan NPK (Rp12.600/kg). Kemungkinan tersalin. | cek harga |
| G47:G50 NPK 12-12-17-2 | Umur 26–32 minggu diberi 20 gram/pokok. Total setahun 165 gram, sedangkan sheet dosis hanya 105 gram. | sinkronkan |
| L104 Jumlah semprot | Penjumlahan berhenti di baris 100, sehingga 3 baris Bayfolan terakhir (baris 101–103) tidak ikut dihitung. | +0,36 jt |
| K12 THR Mandor | THR dikali 12, seolah-olah dibayar tiap bulan. | −0,20 jt |
| K31, H108, K110, H111 | Dikalikan 10 bulan, padahal keterangannya "Maret–Oktober" (8 bulan). | lebih ±16 jt bila memang 8 bulan |
| — | Tidak ada pos pembelian **kecambah** dan **polibag**. | perlu konfirmasi |

### 2.5 BN — RKAP TM (`RKAP TM Binanga Tahun 2027.xlsx › , RKAP Pemel TM`)
| Sel | Masalah (bahasa sederhana) | Seharusnya | Dampak |
|---|---|---|---|
| L61 Dolomit SM II | Biaya diketik manual 10.272.700, tidak sesuai kebutuhan 71,67 sak × Rp43.000. | 3.081.810 | −7,19 jt |
| D63 / L63 | Baris ini sebenarnya Rock Phosphate (harga 147.500), tetapi diberi nama "Dolomit", dan biayanya juga diketik manual 10.272.700. | 95,56 sak × 147.500 = 14.095.100 | +3,82 jt |
| L87 Jumlah kg | Produksi 638.950 kg diketik manual, tidak terhubung ke file Produksi. Bila target produksi berubah, Rp/kg tidak ikut berubah. | tautkan | risiko |

### 2.6 BN — TBM II (`RKAP TBM II BINANGA Tahun 2027.xlsx`)
| Lokasi | Masalah (bahasa sederhana) |
|---|---|
| `, RKAP Pemel TBM II › F59` upah MOP | Kebutuhan dihitung dari kg Rock Phosphate, bukan dari jumlah pokok, sehingga upah memupuk MOP lebih kecil (2.571 kg vs 3.428 kg). |
| `, RKAP Pemel TBM II › F83` bongkar muat | Rumus merujuk sel H52 yang kosong, jadi pupuk umur 16 bulan tidak ikut dihitung. Angka di H83 akhirnya diketik manual (731 sak). |
| `RKB` pupuk KCL & Boron | Rencana bulanan memakai luas TM 31,31 Ha, bukan luas TBM 30,83 Ha. |
| `RKB` pupuk Dolomit/Urea/MOP | Direncanakan 2 kali setahun, padahal RKAP menganggarkan 3 kali (umur 16, 20, 24 bulan). |
| `Areal Statemen` | Blok 2A–2C ditandai "TBM1", padahal berkasnya TBM II. |

### 2.7 JM — RKAP TM (`RKAP TM JM Tahun 2027.xlsx`)
| Lokasi | Masalah (bahasa sederhana) | Seharusnya | Dampak |
|---|---|---|---|
| `, RKAP Pemel TM › J9` Mandor | Rumus menyalin porsi BN (31,31 Ha), padahal keterangan sendiri menulis porsi JM 31,92 Ha. | lihat §5.1 | – |
| `, RKAP Pemel TM › L59` Dolomit SM II | Diketik manual 10.272.700 (angka yang sama dengan BN), tidak sesuai 63,15 sak × Rp43.000. | 2.715.450 | −7,56 jt |
| `, RKAP Pemel TM › D61 / L61` | Baris Rock Phosphate diberi nama "Dolomit" dan biayanya diketik manual 10.272.700. | 84,2 × 147.500 = 12.419.500 | +2,15 jt |
| `, RKAP Pemel TM › F29:F36` | Kebutuhan per Ha dibagi luas BN (31,31), bukan luas JM (31,92). | 31,92 | label |
| `HPP RP per Kg › D8:D16` | Luas tertulis 31,31 dan 29,34 (luas BN). | 31,92 | label |
| `RKAP Panen › H12` | Jumlah janjang 30.719 dihitung dengan berat janjang tahun 2026 (9,18 kg), padahal rencana produksi 2027 memakai 10,19 kg. Seharusnya 27.674 janjang. | 27.674 | −6,09 jt upah panen |
| `RKAP Angkutan › E14 vs G14` | Volume langsir ditulis dua angka berbeda di baris yang sama (141.000 kg dan 94.000 kg); biaya memakai yang lebih besar. | satu angka | −1,41 jt |

### 2.8 JM — Produksi (`RKAP Produksi Janji Matogu Tahun 2027 (3).xlsx`)
| Lokasi | Masalah (bahasa sederhana) |
|---|---|
| `Rencana Produksi 2027 › C65:C73` | Mulai April, tiap bulan mengambil persentase bulan yang salah (April memakai % Januari, Mei memakai % Februari, dst.). Jumlah 12 bulan hanya **231.728 kg**, tidak sama dengan target **282.000 kg**. |
| `Rencana Produksi 2027 › G62:G73` | Persentase sebaran per bulan yang dipakai adalah sebaran produksi **BN tahun 2023**, bukan pola panen JM sendiri. |
| `Rencana Produksi 2027 › D74` | Total janjang dihitung dengan berat janjang 9,18 kg, sedangkan rencana bulanan memakai 10,19 kg. |
| `Rencana panen perminggu › R13:R17` | Rumus rusak (#REF!), sehingga realisasi per rotasi tidak terbaca. |

---

## 3. Harga bahan tidak seragam dalam satu kebun (aturan #1)

| Kebun | Bahan | Harga yang ditemukan | Lokasi (file › sheet › sel) |
|---|---|---|---|
| **KP** | **Urea** | Rp472.500/sak | `RKAP TM KP Tahun 2027 (2).xlsx › , RKAP Pemel TM › J67` |
| | | **Rp615.000/sak** | `RKAP TBM II KP Tahun 2027 (3).xlsx › , RKAP Pemel TBM II › J56, J64, J74` |
| | | **Rp615.000/sak** | `RKAP TBM III KP Tahun 2027 (1).xlsx › , RKAP Pemel TBM III › I59, I67, I79` |
| **KP** | **Decis** | Rp50.000/L | `RKAP BIBITAN KP Tahun 2027 (2).xlsx › RKAP BIBITAN › J20` |
| | | Rp60.000/L | `RKAP BIBITAN KP Tahun 2027 (2).xlsx › RKAP BIBITAN › J66:J77` |
| | | **Rp290.000/L** | `RKAP TBM II KP Tahun 2027 (3).xlsx › , RKAP Pemel TBM II › J88` |
| | | **Rp290.000/L** | `RKAP TBM III KP Tahun 2027 (1).xlsx › , RKAP Pemel TBM III › I90` |
| **KP** | **Bayfolan** | Rp65.000/L | `RKAP BIBITAN KP Tahun 2027 (2).xlsx › RKAP BIBITAN › J19` |
| | | **Rp180.000/L** | `RKAP BIBITAN KP Tahun 2027 (2).xlsx › RKAP BIBITAN › J92:J103` |
| KP | Upah memupuk | Rp13.000/sak | `RKAP TM KP Tahun 2027 (2).xlsx › , RKAP Pemel TM › J52, J54, J64, J66` |
| | | Rp20.000/sak | `RKAP TBM II KP Tahun 2027 (3).xlsx › , RKAP Pemel TBM II › J51, J53, J55, J57, …`; `RKAP TBM III KP Tahun 2027 (1).xlsx › , RKAP Pemel TBM III › I54, I56, I58, I60, …` |
| BN | Upah memupuk | Rp12.000/sak | `RKAP TM Binanga Tahun 2027.xlsx › , RKAP Pemel TM › J48, J50, J52, J54, J60, J62, J64, J66` |
| | | Rp20.000/sak | `RKAP TBM II BINANGA Tahun 2027.xlsx › , RKAP Pemel TBM II › J53, J55, J57, J59, J62, J70` |
| BN | Upah serak jangkos | Rp15/kg | `RKAP TM Binanga Tahun 2027.xlsx › , RKAP Pemel TM › J75` |
| | | Rp20/kg | `RKAP TBM II BINANGA Tahun 2027.xlsx › , RKAP Pemel TBM II › J96` |

Harga bahan BN dan JM sudah konsisten (Urea 472.500; KCL 430.000; Dolomit 43.000; RP 147.500; Borate 1.125.000). Perbedaan antar kebun yang wajar cukup dicatat: Dolomit KP 34.500 vs BN 43.000; Borate KP 1.325.000 vs BN 1.125.000; MOP KP 475.000 vs KCL BN 430.000.

Catatan BN vs JM (satu tim, kemungkinan satu pemasok/armada), tarifnya berbeda: angkutan jangkos 50 vs **150**/kg, premi supir 30.000 vs 50.000/trip, upah muat 40 vs 50/kg, konsumsi 50.000 vs 30.000, puding 60.000 vs 50.000, tunas 5.000 vs 4.000/pokok, premi brondolan 5% vs 3% produksi.

---

## 4. Rumus kebutuhan bahan berbeda antar kebun (aturan #2)

| Kegiatan | KP TM | BN TM | JM TM | KP TBM II | KP TBM III | BN TBM II |
|---|---|---|---|---|---|---|
| Semprot anak kayu (pokok/kep) | 8 | 8 | 8 | 8 | 8 | **6** |
| Semprot lalang (pokok/kep) | **15** (dari 19.186) | **25** | **10** | **30** | **25** | **30** |
| Perekat pada semprot lalang | tidak ada | ada | ada | ada | ada | ada |
| Upah borate | Ha ÷ 1,5 HK | 1 HK/Ha | 1 HK/Ha | Ha ÷ 1,5 | Ha ÷ 1,5 | – |
| Premi poding | 37 keft hardcode, 1× | keft/100 × 2 | keft/100 × 2 | – | – | keft/100 × 2 |
| Sensus pokok | 162,87 HK × 15.000 | Ha/2 HK × 65.000 | Ha/2 HK × 65.000 | – | – | – |
| Kumbang tanduk (kep) | – | – | – | pokok/250×3, ×12, @65.000 | pokok/250/2×3, ×12 | pokok/10, ×2, @8.000 |
| Pastop (L) | – | – | – | kep×30×12/1000 | kep×30/1000×2, ×12 | 14 L hardcode ×2 |
| Semprot mukuna | – | – | – | pokok×20%/5 | pokok/2/5 (50%) | – |
| Buka piringan (rotasi) | – | – | – | 6 | 6 | 3 |
| Sisip | – | – | – | 5 pkk/Ha @7.000 | 2 pkk/Ha @7.000 | 1% @10.000 |
| Bongkar muat pupuk | 2.500/sak, 1 tahap | 2.000 + 1.500 | 2.000 + 1.500 | 2.500 | 2.500 | 2.000 |

Konversi TSP → RP: lembar Rekom PPKS menghitung 0,75 kg TSP × 46/21 = **1,64 kg RP** (SM I) dan 1,095 kg (SM II), tetapi RKAP BN & JM memakai **1,5 dan 1,0 kg**, ±9% di bawah setara rekomendasi.

KP TM memakai dosis seragam (NPK 3,25 + 2,25; Urea 1; Dolomit 2), padahal rekom PPKS per blok lebih tinggi: NPK 110.842 kg vs RKAP 105.523 kg (≈ +106 sak, **+52,7 jt**), Urea 19.954 vs 19.186 kg (+7,3 jt).

---

## 5. Anomali data & alokasi

### 5.1 Biaya bersama tim BN–JM dibebankan ganda
- Mandor pemeliharaan (Rp2.336.400/bulan): BN TM `31,31/62,14` + BN TBM `30,83/62,14` + JM `31,31/62,14` = **150%**. Biaya dianggarkan 42,16 jt vs gaji setahun 28,04 jt (**lebih 14,13 jt**). Bila satu mandor menangani ketiga areal, pembaginya = 31,31 + 30,83 + 31,92 = **94,06 Ha**.
- BPJS, tunjangan kendaraan, lembur, THR mandor (≈8,32 jt/tahun) dibebankan **penuh** di BN TM, BN TBM II, dan JM, padahal keterangannya sendiri menulis "untuk 2 areal". KP mengalokasikan pos-pos ini sesuai porsi luas, jadi metodenya tidak seragam.
- Mandor panen BN & JM masing-masing dianggarkan penuh (28,04 jt + lembur + THR). Perlu dikonfirmasi apakah memang dua orang.
- Angkutan JM: supir, servis, ban, dan mekanik ditulis "Biaya dari Binanga" (Rp0), sementara BN membebankan 100% ke BN. Akibatnya HPP BN terlalu tinggi dan JM terlalu rendah. Sebaiknya dialokasikan per kg TBS.
- JM membebankan solar truk **dan** solar Taft untuk 158 trip TBS yang sama (2 × 15,8 jt). BN: 154 trip truk + 77 trip Taft.

### 5.2 Pos ganda
- Langsir TBS dianggarkan di **Panen** dan di **Angkutan** sekaligus: BN (2,88 jt + 3,84 jt), JM (2,82 jt + 4,23 jt).
- KP jangkos: biaya angkut jangkos ada di Pemel TM (192 trip sendiri + angkutan luar 3.734 t) **dan** di Angkutan (premi supir jangkos 52 trip/bln, uang loder & uang jalan jangkos 596 trip; angka 596 sama dengan jumlah trip TBS, kemungkinan tersalin).
- KP TBM II dan TBM III masing-masing menganggarkan pemeliharaan jalan manual 24 HK × 12 bulan (18,72 jt) dan jembatan 10 jt. Perlu dicek apakah tumpang tindih dengan jalan di TM.

### 5.3 Jumlah pokok tidak konsisten
Jumlah pokok adalah dasar hitung kebutuhan pupuk, racun, dan upah tunas. Bila satu kebun memakai angka pokok yang berbeda-beda di tiap sheet, kebutuhan bahan dan biayanya ikut berbeda, dan tidak jelas angka mana yang benar.

| Kebun | Angka pokok yang dipakai | Akibatnya |
|---|---|---|
| **KP TM** | Areal Statemen dan pupuk: **19.186** pokok. Semprot anak kayu (`, RKAP Pemel TM › F32`) dan tunas pokok (`F93`): **19.412** pokok. | Semprot dan tunas dianggarkan untuk 226 pokok yang tidak ada di Areal Statemen. |
| **BN TM** | Judul sheet Pemel: **4.502**. Pupuk (`F47`, `F59`): **4.778**. Tunas (`H79`) dan Areal Panen: **4.470**. Rekom PPKS: **4.265**. Judul sheet Panen & Angkutan: **4.571** (ini justru jumlah pokok TBM II). | Ada lima angka untuk satu areal. Pupuk dihitung dari angka terbesar (4.778). |
| **BN TM** | Areal TM 31,31 Ha ternyata juga berisi ±308 pokok TBM (TT 2023 dan sisipan 2025). | Pokok muda ini ikut diberi dosis pupuk TM. |
| **JM TM** | Pupuk memakai **4.210** pokok, yang di dalamnya termasuk 28 pokok **mati** dan 10 pokok jantan. Tunas memakai 3.700 pokok (produktif saja). | Pupuk dianggarkan juga untuk pokok yang sudah mati. |

---

## 6. HPP tertulis (belum termasuk biaya umum/gaji staf — templat BPN masih kosong)

| Kebun | Pemel TM | Panen | Angkutan | Total | Rp/kg |
|---|---|---|---|---|---|
| KP (3.527 t) | 2.203,1 jt | 710,9 jt | 611,4 jt | 3.525,4 jt | 999,5 |
| BN (638,95 t) | 594,9 jt | 205,2 jt | 187,0 jt | 987,1 jt | 1.544,8 |
| JM (282 t) | 432,6 jt | 148,8 jt | 79,5 jt | 660,9 jt | 2.343,6 |

Angka ini akan bergeser setelah koreksi di atas (KP naik ±70–125 jt; BN/JM turun setelah alokasi biaya bersama diperbaiki).

---

## 7. Rekomendasi
1. **Perbaiki kesalahan rumus di §2**, terutama yang berdampak besar: pupuk Main Nursery, premi brondolan, herbisida KP TM, babat TBM KP, dan rencana produksi bulanan JM. Kunci templat: kolom Total selalu `Kebutuhan × Tarif × Rotasi`, tanpa angka yang diketik manual.
2. **Tetapkan satu tabel harga bahan per kebun** (§3) yang dirujuk semua sheet. Prioritas: Urea, Decis, dan Bayfolan di KP. Seragamkan juga tarif upah memupuk dalam satu kebun.
3. **Tetapkan satu tabel norma kebutuhan** (pokok/kep, HK/Ha, rotasi, konversi TSP→RP) yang berlaku untuk KP, BN, dan JM (§4). Pakai dosis rekom PPKS per blok, bukan dosis rata.
4. **Tetapkan kunci alokasi biaya tim BN–JM** (mandor, armada, solar) berdasarkan luas atau kg TBS, dan hapus pos ganda langsir serta angkutan jangkos (§5.1, §5.2).
5. **Satukan jumlah pokok** per kebun dari Areal Statemen dan rujuk angka itu di semua sheet. Keluarkan pokok mati dari dasar hitung pupuk, dan pisahkan pokok TBM dari areal TM BN (§5.3).
6. **Putus tautan ke file luar** di RKAP TM KP dan sambungkan Rp/kg BN ke sheet Produksi, agar HPP otomatis ikut bila target produksi berubah.
