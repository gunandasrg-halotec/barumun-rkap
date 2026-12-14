# Runbook S2-23 — impor ulang data awal RKAP 2027

**Tanggal** : 8 Desember 2026 · **Disiapkan oleh** : Claude Code · **Dasar kode** : `main` @ `59e18b7`
**Story** : S2-23 (5 poin, prioritas 1) · **Acuan** : Backlog Sprint 2 §S2-23 · Handover Sprint 2 §3C

Berkas ini **menyiapkan** S2-23, bukan menjalankannya. Impor belum dijalankan di mana pun dari sesi ini.
Semua angka di bawah berasal dari *dry run* lokal (tanpa `--simpan`) pada basis data pengembangan.

---

## 1. Keadaan sekarang: apa yang sudah ada di produksi

Menurut memo seed 6 Desember 2026 (lingkungan **produksi**, versi v0 tahun 2027), sebagian data awal
**sudah tersimpan di produksi** — termasuk dua unit dengan angka yang kemudian terbukti salah oleh S2-20:

| Workbook | Unit | Keadaan di produksi | Nilai tersimpan | Nilai Excel yang benar |
| :--- | :--- | :--- | ---: | ---: |
| RKAP BIBITAN KP | KP | **disimpan** | Rp 50.457.803 | **Rp 130.890.803** |
| RKAP TBM II KP | KP | **disimpan** | Rp 217.333.715 | **Rp 117.058.272** |
| RKAP Produksi KP / BN / JM | KP, BN, JM | disimpan (12 bulan) | — | — |
| TM KP, TM BN, TM JM, TBM II BN, TBM III KP | KP, BN, JM | **tertahan** (batch belum disimpan) | — | — |

Dua baris pertama itulah yang menjadi alasan S2-23 ada. Keduanya **harus diganti lewat jalur impor**
(batch impor baru menggantikan baris impor lama), **bukan** `DELETE` di basis data.

Lima batch yang tertahan adalah yang muncul sebagai *"5 batch belum disimpan"* di layar Impor Excel dan
yang membuat kelengkapan KP 0% (S2-21).

> **Perhatian.** Backlog meminta S2-23 dijalankan di **staging lebih dulu**, tetapi pemilik produk
> memastikan pada 8 Des 2026 bahwa **lingkungan staging belum ada** — sejalan dengan Handover Sprint 1 §6 —
> sedangkan impor sebelumnya sudah berjalan langsung di produksi. Lingkungan uji penggantinya dibahas di
> **§6**, dan langkah §4 dijalankan di lingkungan itu, bukan di produksi.

---

## 2. Prasyarat — harus benar **sebelum** impor dijalankan

| # | Prasyarat | Keadaan | Penanggung jawab |
| :--- | :--- | :--- | :--- |
| 1 | Perbaikan operand impor (S2-20) ada di lingkungan tujuan | ✅ di `main` sejak PR #18 | — |
| 2 | Pos default Pemeliharaan TM (S2-11) | ✅ di `main` sejak PR #18 | — |
| 3 | Gaji & Biaya Umum unit ternak (S2-24) | ✅ di `main` sejak PR #18 | — |
| 4 | **Master satuan** terisi | ✅ **30 baris di produksi** — 27 semula, ditambah EKOR, GONI, KANDANG beserta sinonim `Tdn`/`Liter/Ha`/`Kg/Ha` yang dimuat 8 Des (§6B) | — |
| 5 | **Master bahan** terisi | ✅ **26 baris di produksi**; 10 di antaranya belum punya harga | — |
| 6 | **Master kegiatan** terisi (+ `pos_anggaran_default`) | ✅ **34 baris di produksi**, dimuat 8 Des oleh ADMIN (`dibuat=34 gagal=0`). Diperiksa sesudahnya: tidak ada `pos_anggaran_default` kosong, tidak ada baris nonaktif, seluruh `satuan_basis` cocok ke master satuan. Sebaran pos A1 2 · A2 3 · A3 2 · A4 4 · A5 1 · C1 13 · C2 6 · T 3 | — |
| 6a | **Harga bahan per kebun** | ✅ **bekerja sebagaimana mestinya** — `harga_satuan` berkolom `kebun_ref` dan diisi dari workbook kebun itu sendiri saat impor disimpan. Baris yang ada baru KP karena baru impor KP yang pernah disimpan | — |
| 7 | Sembilan baris "satuan tarif Excel ≠ satuan harga master" diputuskan | ✅ **diselesaikan 14 Des dengan cara lain** — ke-12 baris bersatuan bermasalah (§6B) **tidak diimpor**; unit menginput ulang lewat form. Tidak ada pembetulan workbook (§3A) | — |
| 7a | Sepuluh baris "satuan tidak dikenal" | ✅ **selesai 8 Des** — EKOR, GONI, KANDANG ditambahkan, `Tdn`/`Liter/Ha`/`Kg/Ha` jadi sinonim, `Premi` → **ORANG** (premi = upah), Minyak Gemuk → **KG**. Tidak ada satuan baru selain ketiga di atas; §6B perkara A | — |
| 8 | Referensi sub-kategori PDO aktif | ❓ lingkungan uji memakai `MCP_FAKE` (39 referensi, 0 aturan terpakai), jadi angkanya tidak mewakili; di produksi API menjangkau `mcp-pdo` lewat `JARINGAN_TAMBAHAN` | Tim PDO / ADMIN |
| 9 | Pengguna `--sebagai` sungguhan yang pernah masuk | ✅ ada Manajer Keuangan sungguhan di produksi; dipakai pada gladi §6A | — |
| 10 | Tahun 2027 terbuka dan versi v0 ada di lingkungan tujuan | ✅ v0 berstatus draf, dipastikan 8 Des | — |
| 11 | **Templat Gaji & Biaya Umum terisi (X-04)** | ⏳ dijadwalkan 14–18 Des; berkas di `DOCS/data` masih kosong | Unit KP, KP-Ternak, BN, JM, SS |
| 12 | Jalur impor untuk unit **ternak** | ✅ **selesai 8 Des** — `excel_kebun_2027` kini diterima unit ternak; lihat `issues/Isu_Impor_Unit_Ternak_Belum_Punya_Jalur_Excel.md` §Keputusan | — |

Baris 4, 5, 9, dan 10 dipastikan pada 8 Des lewat gladi §6A. Yang tersisa — **6, 7, 8, 11** — tidak satu
pun dapat diselesaikan dari sesi pengkodean: semuanya data atau keputusan pemilik produk.

---

## 3. Tabel rekonsiliasi untuk disetujui (kriteria penerimaan 2)

Diverifikasi ulang 8 Des 2026 dengan dry run lokal pada `main`; angkanya identik dengan Handover Sprint 2 §3C,
dan tercakup uji acuan `ParserExcelTest`.

> **Sudah tersusul gladi.** Tabel di bawah berasal dari parser + CALC-01 saja. Gladi di lingkungan uji pada
> hari yang sama (§6A) membuktikan **12 dari 14 barisnya tepat**, tetapi dua baris TM (BN dan JM) bergeser
> terhadap harga master sungguhan. **Angka yang mengikat untuk impor adalah §6A, bukan tabel ini.**

| Unit | Pusat biaya | Baris | Total Excel | Total hitung | Selisih |
| :--- | :--- | ---: | ---: | ---: | ---: |
| KP | TM | 55 | 2.203.101.670 | 2.203.101.670 | 0 |
| KP | PNN | 16 | 710.902.635 | 710.902.635 | 0 |
| KP | ANG | 39 | 611.405.920 | 611.405.920 | 0 |
| KP | TBM2 | 50 | 117.058.272 | 117.058.272 | 0 |
| KP | TBM3 | 52 | 702.344.717 | 702.344.717 | 0 |
| KP | BIB | 85 | 130.890.803 | 130.890.803 | 0 |
| BN | TM | 47 | 594.943.080 | 591.574.590 | **−3.368.490** |
| BN | PNN | 21 | 205.155.949 | 205.155.949 | 0 |
| BN | ANG | 31 | 186.964.000 | 186.964.000 | 0 |
| BN | TBM2 | 50 | 436.007.058 | 436.007.058 | 0 |
| JM | TM | 46 | 432.621.148 | 427.210.698 | **−5.410.450** |
| JM | PNN | 21 | 148.788.128 | 148.788.128 | 0 |
| JM | ANG | 32 | 79.490.000 | 79.490.000 | 0 |
| KP-Ternak | TRN | 10 | 257.680.000 | 257.680.000 | 0 |

**Dua selisih yang tersisa** (BN TM, JM TM) seluruhnya berasal dari empat baris *"Bahan : Dolomit"* yang sel
Total-nya **diketik tangan** di Excel — angka yang sama (`10272700`) pada dua baris bertarif berbeda di dua
berkas unit berbeda, sehingga tidak dapat diturunkan dari operand mana pun. Baris itu memunculkan
`ERR-IMP-13` untuk diputuskan manusia; lihat `issues/Isu_Arsitek_Total_Dolomit_Diketik_Tangan.md`.

Catatan teknis: total hitung TM KP sebenarnya Rp 2.203.101.671 — beda **Rp 1** dari Excel karena pembulatan
per baris, dan dilaporkan sebagai selisih 0 setelah pembulatan. Tidak perlu tindakan.

### Persetujuan

**Disetujui pemilik produk (Gunanda Siregar) pada 8 Desember 2026**, atas tabel 14 baris di atas —
termasuk baris `KP-Ternak · TRN · Rp 257.680.000` yang baru dapat diimpor sejak hari yang sama, dan
termasuk dua selisih Dolomit yang dijelaskan di bawah tabel.

Yang **diizinkan** oleh persetujuan ini: menjalankan langkah 4.1–4.5 di **staging**, begitu prasyarat §2
yang tersisa terpenuhi.

Yang **belum** diizinkan: impor ke **produksi**. Langkah 4.6 mensyaratkan persetujuan kedua, yaitu atas
rekonsiliasi hasil impor staging yang sesungguhnya (total pohon anggaran vs Excel), bukan atas tabel ini.
Tabel ini berasal dari parser + CALC-01, sehingga belum memuat pengaruh penyeragaman harga master
(`ERR-IMP-12`, K-07) yang hanya terlihat bila master harga terisi.

---

## 3A. Revisi 14 Des 2026 — 12 baris bersatuan bermasalah **tidak diimpor**

Pemilik produk memutuskan 14 Des: data bermasalah **dilupakan dari impor**, dan unit **menginput ulang lewat
form di aplikasi**. Jadi permintaan pembetulan workbook
(`Permintaan_Pembetulan_Workbook_RKAP_2027_2026-12-08.md`) **tidak lagi dikirim**.

Impor tidak punya cara mengecualikan baris: `AlurImpor::simpan` menolak batch yang masih punya satu
temuan bertingkat galat, dan `konfirmasi` hanya menerima peringatan. Maka dibuat **salinan kerja**
workbook dengan ke-12 baris dikosongkan (kolom B–N), disimpan di `Claude outputs/sprint2-s223/salinan_kerja/`
di mesin pemilik produk (tidak di repositori), dan dipakai lewat `--dir=`:

```bash
php artisan rkap:impor-data-sumber --sebagai=<email> --unit=KP --dir=<folder salinan_kerja>
```

`DOCS/data` **tidak diubah**. Sebelum dikosongkan, tiap baris dicek dulu cocok dengan uraian yang
diharapkan; satu saja tidak cocok, pembuatan salinan berhenti.

### Nilai yang dikecualikan (total Excel per baris)

| Unit | Berkas | Baris | Uraian | Pusat biaya | Rp |
| :--- | :--- | ---: | :--- | :--- | ---: |
| KP | TM KP | r17 | Bahan : Batu Padas | TM | 62.400.000 |
| KP | RKAP Angkutan (TM KP) | r43 | Minyak Gemuk | ANG | 4.200.000 |
| KP | TBM III KP | r17 | Bahan : Batu Padas | TBM3 | 5.200.000 |
| KP | TBM III KP | r41 | − Round up | TBM3 | 1.746.816 |
| KP | TBM III KP | r42 | − Mantab/Perekat | TBM3 | 65.506 |
| BN | TBM II BN | r36 | − Round up | TBM2 | 1.459.200 |
| BN | TBM II BN | r37 | − Mantab | TBM2 | 54.720 |
| BN | TBM II BN | r39 | Premi Poding Semprot | TBM2 | 548.520 |
| BN | TBM II BN | r93 | Bahan : Decis | TBM2 | 8.120.000 |
| BN | TM Binanga | r33 | − Metsul | TM | 215.010 |
| JM | TM JM | r31 | − Metsul | TM | 189.450 |
| JM | TM JM | r38 | Premi Poding | TM | 568.350 |
| | | | **Jumlah** | | **84.767.572** |

Per unit: KP **73.612.322** · BN **10.397.450** · JM **757.800**. Batu padas saja Rp67,6 juta (80%).

### Tabel rekonsiliasi revisi (untuk persetujuan kedua)

Dry run di lingkungan uji 14 Des, dari salinan kerja. Kolom *Total Excel semula* adalah tabel §3 yang
sudah Anda setujui; selisih terhadap kolom berikutnya **persis sama** dengan nilai yang dikecualikan di
atas — tidak ada angka lain yang bergeser.

| Unit | Pusat biaya | Total Excel semula | Dikecualikan | Total Excel salinan kerja | Total hitung | Selisih |
| :--- | :--- | ---: | ---: | ---: | ---: | ---: |
| KP | TM | 2.203.101.670 | 62.400.000 | 2.140.701.670 | 2.140.701.671 | 0 |
| KP | PNN | 710.902.635 | 0 | 710.902.635 | 710.902.635 | 0 |
| KP | ANG | 611.405.920 | 4.200.000 | 607.205.920 | 607.205.920 | 0 |
| KP | TBM2 | 117.058.272 | 0 | 117.058.272 | 117.058.272 | 0 |
| KP | TBM3 | 702.344.717 | 7.012.322 | 695.332.396 | 695.332.396 | 0 |
| KP | BIB | 130.890.803 | 0 | 130.890.803 | 130.890.803 | 0 |
| BN | TM | 594.943.080 | 215.010 | 594.728.070 | 581.373.560 | **−13.354.510** |
| BN | PNN | 205.155.949 | 0 | 205.155.949 | 205.155.949 | 0 |
| BN | ANG | 186.964.000 | 0 | 186.964.000 | 186.964.000 | 0 |
| BN | TBM2 | 436.007.058 | 10.182.440 | 425.824.618 | 425.824.618 | 0 |
| JM | TM | 432.621.148 | 757.800 | 431.863.348 | 417.653.998 | **−14.209.350** |
| JM | PNN | 148.788.128 | 0 | 148.788.128 | 148.788.128 | 0 |
| JM | ANG | 79.490.000 | 0 | 79.490.000 | 79.490.000 | 0 |
| KP-Ternak | TRN | 257.680.000 | 0 | 257.680.000 | 257.680.000 | 0 |

Dua selisih yang tampak (BN TM −13,35 juta, JM TM −14,21 juta) **bukan cacat salinan kerja**: itulah
dua baris Rock Phosphate berlabel Dolomit yang belum dipetakan. Setelah dipetakan di layar Impor Excel
(§4.3) keduanya kembali ke −3.368.490 dan −5.410.450, yaitu total Dolomit yang diketik tangan di Excel
(§6A temuan 2).

### Yang masih tersisa di batch (14 Des)

| Kode | Tingkat | Jumlah | Penyelesaian |
| :--- | :--- | ---: | :--- |
| `ERR-IMP-03` | galat | **0** | selesai — penghalang satuan hilang |
| `ERR-IMP-10` / `-11` / `-12` | peringatan | 2 / 2 / 2 | dua baris Rock Phosphate; dipetakan di layar (§4.3) |
| `ERR-IMP-13` | peringatan | 7 | total Dolomit diketik tangan; terima angka hitung ulang |
| `FR-IMP-08` | peringatan | 36 | konfirmasi penggantian rencana produksi unit |
| `ERR-IMP-14` | **galat** | **543** | sub-kategori PDO tidak dapat ditentukan — **lihat catatan** |

**Catatan `ERR-IMP-14`.** Angka 543 di atas khas lingkungan uji (`MCP_FAKE`, 0 aturan terpakai). Di produksi
hasilnya berbeda — lihat dry run produksi di bawah.

### Dry run di **produksi**, 14 Des 2026 (tanpa `--simpan`)

Atas persetujuan pemilik produk, salinan kerja dijalankan di produksi tanpa `--simpan`, atas nama Manajer
Keuangan sungguhan (Toto, `MANAJER_KEUANGAN`). Server memakai MCP sungguhan (`MCP_FAKE=false`): **aturan
sub-kategori 28, referensi PDO aktif 78**.

| Unit | Berkas | Baris | Galat | Temuan (peringatan) | Total Excel = hitung? |
| :--- | ---: | ---: | ---: | ---: | :--- |
| KP | 5 | 72+120+62+61+97 | **0** | 12, 2, 1, 0, 0 | ya, semua pusat biaya (TM selisih Rp1 pembulatan) |
| BN | 3 | 76+99+49 | **0** | 12, 5, 0 | ya, kecuali TM **−13.354.510** (dua baris Rock Phosphate belum dipetakan) |
| JM | 2 | 51+100 | **0** | 12, 5 | ya, kecuali TM **−14.209.350** (sama) |

- **`ERR-IMP-14` = 0.** Setiap baris mendapat usulan sub-kategori (108, 50, 49, 85 baris pada berkas KP; 98 dan
  46 pada BN; 97 pada JM). Kekhawatiran 543 galat **tidak terjadi di produksi**: tidak ada pemetaan
  sub-kategori manual yang tersisa.
- **Total identik dengan lingkungan uji** pada setiap pusat biaya, jadi tabel §3A berlaku apa adanya di
  produksi.
- Temuan yang tersisa, semuanya peringatan: 36 × `FR-IMP-08` (penggantian rencana produksi, dikonfirmasi di
  layar); 4 baris Dolomit `ERR-IMP-13` + 2 × `-10/-11/-12` (dua baris Rock Phosphate, dipetakan di layar);
  dan **tiga baris `ERR-IMP-13` baru di berkas KP** — TBM II KP r77 (Borate, −Rp0,02), TM KP r59 dan r74
  (Cucian Beras, +Rp0,02 masing-masing). Itu pembulatan desimal, bukan selisih nilai; tetap dikonfirmasi
  manusia di layar karena `--konfirmasi` memang tidak menyentuh `ERR-IMP-13`.
- **KP-Ternak — dijalankan sesudah PR #21 digabung (14 Des), dan ternyata belum bersih.** Sebelum #21,
  produksi menolak unit ternak ("impor Excel hanya untuk unit kebun"). Sesudahnya jalurnya aktif dan
  angkanya benar (10 baris, Excel = hitung = **Rp257.680.000**, selisih 0), **tetapi seluruh 10 baris
  bergalat `ERR-IMP-14`**: tidak satu pun uraian ternak tercakup aturan sub-kategori
  (`peta_subkategori_pdo.json` belum punya pusat biaya TRN). Penyimpanan baru bisa setelah Manajer Keuangan
  memilih sub-kategori PDO untuk tiap baris di layar — lihat daftarnya di bawah.

**Jejak yang tertinggal di produksi** — dry run tetap mengunggah berkas dan membuat batch: **10 batch baru
berstatus `divalidasi`** atas nama Toto (KP 5, BN 3, JM 2), sehingga `divalidasi` naik dari 5 ke 15. Tidak
ada yang **disimpan**: `disimpan` tetap 11. Batch baru tampil di layar Impor Excel sebagai batch tertunda dan
dapat langsung dipakai untuk pemetaan §4.3. Lima batch lama (berkas asli, masih memuat 12 baris bermasalah)
belum dibatalkan; itu langkah 4.2. Berkas sementara di server (`/tmp/salinan_kerja`) sudah dihapus.

#### Daftar sub-kategori yang harus dipilih manusia — KP-Ternak (`ERR-IMP-14`)

Disiapkan sesuai aturan "pemetaan sub-kategori diselesaikan manusia di layar Impor Excel — siapkan
daftarnya, jangan putuskan sendiri". Ke-10 baris ini **belum diputuskan siapa pun**:

| Baris | Uraian | Rp | Kelompok Excel |
| ---: | :--- | ---: | :--- |
| r8 | Upah Anak Kandang | 50.400.000 | Gaji |
| r9 | Upah Petugas Balai Peternakan | 120.000.000 | Gaji |
| r10 | THR Anak Kandang | 4.200.000 | Gaji |
| r11 | THR Petugas Balai Peternakan | 5.000.000 | Gaji |
| r14 | Suntik/Vaksin Ternak | 32.800.000 | Pemeliharaan Ternak 82 Ekor |
| r15 | Garam (Bal) | 3.000.000 | Pemeliharaan Ternak 82 Ekor |
| r16 | Molase/ Tetes Tebu (Ltr) | 21.600.000 | Pemeliharaan Ternak 82 Ekor |
| r17 | Solid | 4.680.000 | Pemeliharaan Ternak 82 Ekor |
| r21 | Buat Kandang Karantina | 15.000.000 | Lain - Lain |
| r22 | Piket Lebaran Jaga Ternak | 1.000.000 | Lain - Lain |
| | **Jumlah** | **257.680.000** | |

Jalan pintas yang **tidak** diambil: menambahkan aturan TRN ke `peta_subkategori_pdo.json`. Itu memutuskan
sub-kategori atas nama pemilik produk dan akan berlaku untuk semua impor ternak berikutnya.

---

## 4. Langkah pelaksanaan (urut)

Jalankan di **lingkungan uji** lebih dulu — staging bila sudah ada, atau penggantinya menurut §6.
Produksi hanya setelah rekonsiliasi di lingkungan uji itu disetujui pemilik produk.

**4.1 Dry run per unit — tanpa `--simpan`**

```bash
php artisan rkap:impor-data-sumber --sebagai=<email Manajer Keuangan> --unit=KP
```

Ulangi untuk `--unit=BN`, `--unit=JM`, dan `--unit=KP-TERNAK`. Perintah mencetak sendiri, per berkas: jumlah baris, jumlah temuan
dan galat, tabel **Total Excel vs total hitung per pusat biaya**, dan jumlah baris yang belum punya
sub-kategori PDO. Catat keluarannya; bandingkan dengan tabel §3.

**4.2 Bersihkan batch lama yang tertahan**

Tambahkan `--bersihkan` pada perintah yang sama. Ini membatalkan batch unit sasaran yang belum tersimpan
(lima batch di §1). Data KP yang salah (TBM II, Bibitan) diganti lewat **jalur impor** — batch baru
menggantikan baris impor lama. **Jangan** menghapus baris langsung di basis data.

**4.3 Pemetaan oleh manusia — di layar Impor Excel, bukan di baris perintah**

Manajer Keuangan menyelesaikan temuan `ERR-IMP-10` (bahan tidak cocok ke master) dan usulan sub-kategori PDO
satu per satu. **Jangan memakai `--konfirmasi` untuk peringatan selisih nilai/tarif** — sejak commit
`a131dda` opsi itu memang tidak lagi menyentuh `ERR-IMP-10/11/12/13`, dan tombol konfirmasi borongan di layar
juga tidak. Keempatnya mengubah angka anggaran.

**Pemetaan yang sudah diputuskan pemilik produk 8 Des** (§6A temuan 2) — petakan ke master bahan
**Rock Phosphate**, bukan Dolomit:

| Berkas | Baris | Uraian di Excel | Petakan ke |
| :--- | ---: | :--- | :--- |
| `RKAP TM Binanga Tahun 2027.xlsx` | r63 | Bahan : Dolomit — Rp147.500 | **Rock Phosphate** |
| `RKAP TM JM Tahun 2027.xlsx` | r61 | Bahan : Dolomit — Rp147.500 | **Rock Phosphate** |

Baris Dolomit yang sungguhan (TM BN r61, TM JM r59, masing-masing Rp43.000) dibiarkan sebagai Dolomit.
Keempatnya tetap muncul sebagai `ERR-IMP-13` karena total di Excel diketik tangan; terima angka hitung
ulang aplikasi — selisihnya sudah tercantum di tabel §3 yang disetujui.

**4.4 Simpan per berkas, lalu rekonsiliasi**

```bash
php artisan rkap:impor-data-sumber --sebagai=<email> --unit=KP --simpan
```

`AlurImpor::simpan` tetap menolak batch yang masih punya galat atau peringatan yang belum dikonfirmasi —
jadi langkah 4.3 memang harus selesai dulu. Setelah tersimpan, bandingkan total tiap pusat biaya di pohon
anggaran dengan tabel §3; selisih yang tersisa harus dijelaskan (mis. penyeragaman harga master `ERR-IMP-12`,
K-07) dan disetujui Manajer Keuangan.

Layar **Impor Excel** kini menampilkan *Status pengisian per pusat biaya* (S2-21): dipakai untuk memastikan
tidak ada pusat biaya yang tertinggal `kosong` atau `batch_tertunda`.

**4.5 Validasi unit**

Jalankan **Validasi unit** untuk KP, KP-Ternak, BN, dan JM. Catat syarat SRS-33 yang belum terpenuhi. Kolom
**Kelengkapan** di Dasbor (S2-01) memakai syarat yang sama, jadi keduanya harus sejalan.

**4.6 Produksi**

Hanya setelah rekonsiliasi di lingkungan uji (§6) disetujui pemilik produk — persetujuan **kedua**, atas
angka hasil impor yang sesungguhnya, bukan atas tabel §3 yang berasal dari parser.

---

## 5. Yang **tidak** tercakup dan alasannya

| Bagian | Alasan |
| :--- | :--- |
| ~~Unit ternak (Ternak KP)~~ | **Sudah tercakup sejak 8 Des.** `AlurImpor::unggah` menerima `excel_kebun_2027` untuk unit ternak, dan `rkap:impor-data-sumber` tidak lagi melewatinya. Jalankan dengan `--unit=KP-TERNAK` seperti unit lain. |
| **Gaji & Biaya Umum** (KP, KP-Ternak, BN, JM, SS) | Templat di `DOCS/data` masih kosong; menunggu X-04 (14–18 Des). |
| **SS** | Belum ada berkas produksi/TM; diisi lewat form. |
| **HO** | Format templat HO belum ada (K-12); di luar cakupan Sprint 2, diisi lewat form/grid nominal. |

---

## 6. Tidak ada lingkungan staging — lingkungan uji pengganti

**Dipastikan pemilik produk 8 Des 2026: lingkungan staging belum ada.** Membangunnya di server yang
sekarang tidak realistis: `infra/deploy/README.md` mencatat server bersama hanya menyisakan **±0,9 GB RAM**
dan PHP-nya 8.3, sehingga gambar API pun dibangun di GitHub, bukan di server. Menumpuk satu tumpukan penuh
kedua di sana berisiko mengganggu produksi yang sedang dipakai.

Tetapi staging di sini hanya dibutuhkan untuk **satu hal**: membuktikan angka impor terhadap master
sungguhan sebelum produksi disentuh. Itu dapat dicapai tanpa server baru.

### Pilihan A — pemulihan basis data produksi ke Docker lokal (disarankan)

CD sudah mencadangkan basis data sebelum tiap rilis: `${DEPLOY_DIR}/.rilis/sebelum-<sha>.sql.gz`, tiga
terakhir disimpan (`infra/deploy/README.md`). Cadangan itu dipulihkan ke tumpukan Docker lokal
(`infra/docker/docker-compose.yml`), lalu seluruh §4 dijalankan di sana.

Yang membuatnya setara staging untuk keperluan S2-23:

- master satuan, bahan, kegiatan, dan harga **sungguhan** — justru penyebab angka lokal selama ini tidak
  mewakili apa pun (§2 prasyarat 4–6);
- lima batch tertahan dan dua unit berangka salah (§1) ada apa adanya, sehingga langkah `--bersihkan` dan
  penggantian lewat jalur impor teruji pada keadaan yang sebenarnya;
- jalur kodenya identik — `rkap:impor-data-sumber` memanggil `AlurImpor` yang sama dengan layar Impor Excel.

Yang **tidak** tercakup, dan harus disadari:

- integrasi MCP sungguhan (PDO, Panen, Mekari). Usulan sub-kategori PDO bergantung pada referensi PDO aktif;
  bila lokal memakai `MCP_FAKE`, jumlah baris "belum punya sub-kategori" tidak mewakili produksi. Arahkan
  MCP ke sumber sungguhan **baca-saja**, atau catat butir ini sebagai yang hanya terbukti di produksi;
- nginx, worker, dan scheduler. Pastikan antrean berjalan (atau `QUEUE_CONNECTION=sync`), karena di server
  impor Excel mengendap diam-diam tanpa `rkap-api-worker`;
- MinIO/penyimpanan berkas: unggahan gagal **diam-diam** bila penyimpanan tidak siap.

Data produksi berisi angka biaya sungguhan: salinan itu tinggal di mesin kerja pemilik produk dan dihapus
setelah selesai. Keputusan menyalinnya ada pada pemilik produk.

### Pilihan B — tunggu staging dibangun

Paling aman, dan satu-satunya yang memenuhi backlog secara harfiah, tetapi membangun staging adalah
pekerjaan infrastruktur tersendiri (server/instance baru, basis data, MinIO, Redis, rahasia MCP) yang tidak
ada di backlog Sprint 2 dan tidak muat di sisa sprint. S2-23 mundur ke sprint berikutnya.

### Pilihan C — langsung ke produksi

**Tidak disarankan dan tidak dijalankan dari sesi ini.** Walaupun tabel rekonsiliasi §3 sudah disetujui dan
penggantian terjadi lewat jalur impor (bukan `DELETE`), angka terhadap master sungguhan belum pernah
terbukti satu kali pun. Produksi sudah pernah menerima angka hasil hitung ulang yang salah dengan cara
seperti ini — itulah sebab S2-23 ada.

**Usul: pilihan A.** Ia memberi satu-satunya hal yang staging dibutuhkan untuk S2-23, dalam hitungan jam,
tanpa server baru; pilihan B tetap benar sebagai pekerjaan terpisah untuk sprint berikutnya.

---

## 6A. Hasil gladi di lingkungan uji (8 Des 2026)

Pilihan A dijalankan: cadangan `sebelum-59e18b7….sql.gz` (7 Des 14.54, dibuat CD sebelum rilis i3)
dipulihkan ke basis data lokal **`rkap_uji`** — terpisah dari `rkap` (pengembangan) dan `rkap_test` (PHPUnit).
Migrasi dijalankan, lalu `rkap:impor-data-sumber` **tanpa `--simpan`** atas 11 berkas, atas nama Manajer
Keuangan sungguhan. Produksi tidak disentuh selain membaca cadangan dan satu kueri hitung baca-saja.

### Temuan 1 — dua total berubah terhadap master sungguhan

Inilah yang tidak dapat dibuktikan tanpa master terisi, dan sebabnya persetujuan kedua (§4.6) ada:

| Unit | Pusat biaya | Tabel §3 (parser) | Gladi (master sungguhan) | Beda |
| :--- | :--- | ---: | ---: | ---: |
| BN | TM | −3.368.490 | **−13.354.510** | −9.986.020 |
| JM | TM | −5.410.450 | **−14.209.350** | −8.798.900 |

**Dua belas baris tabel §3 lainnya tetap persis nol**, termasuk KP TM/PNN/ANG/TBM2/TBM3/BIB,
BN PNN/ANG/TBM2, JM PNN/ANG, dan KP-Ternak TRN Rp 257.680.000.

### Temuan 2 — penyebabnya: dua baris Dolomit yang identitasnya meragukan (**selesai 8 Des**)

> **Ralat.** Versi pertama bagian ini menyebut penyebabnya "harga master hanya ada untuk KP, sehingga BN dan
> JM mewarisi harga KP". **Itu keliru.** Temuan impor yang sesungguhnya diperiksa sesudahnya, dan harga per
> kebun bekerja sebagaimana mestinya: `harga_satuan` memang berkolom `kebun_ref`, dan `PengolahanImpor::
> simpanHarga` menulis harga tiap kebun dari workbook kebun itu sendiri saat impor disimpan. Baris
> `harga_satuan` hanya ada untuk KP semata-mata karena **baru impor KP yang pernah disimpan**.

Temuan sesungguhnya untuk TM Binanga, dibaca dari `impor_temuan` sesudah validasi:

| Kode | Baris | Uraian | Isi |
| :--- | ---: | :--- | :--- |
| `ERR-IMP-12` | r63 | Bahan : Dolomit | Tarif diseragamkan dari **Rp147.500 ke Rp43.000** |
| `ERR-IMP-10` | r63 | Bahan : Dolomit | "Dolomit Rp147.500 di Binanga/JM mungkin **Rock Phosphate**; pilih bahan yang benar" |
| `ERR-IMP-11` | r63 | Bahan : Dolomit | Harga janggal; periksa identitas bahan dan satuan harga |
| `ERR-IMP-13` | r61, r63 | Bahan : Dolomit | Total hasil hitung ulang berbeda dari Excel |
| `ERR-IMP-03` | r33 | Metsul | **Satuan tarif Excel berbeda dari satuan harga master bahan** |

Jadi seluruh selisih TM Binanga dan TM JM berasal dari **dua baris Dolomit per berkas** yang sudah dikenal
sejak S2-20 (`issues/Isu_Arsitek_Total_Dolomit_Diketik_Tangan.md`): Rp147.500 pada baris berlabel Dolomit
hampir pasti **Rock Phosphate** — harga master Rock Phosphate memang Rp125.000 dan Dolomit Rp43.000 di
Binanga. Aplikasi sudah punya aturan khusus untuk kasus ini dan menolak memutuskannya sendiri.

#### Keputusan pemilik produk, 8 Des 2026 — baris itu **Rock Phosphate**

Pemilik produk memutuskan baris Rp147.500 berlabel "Bahan : Dolomit" di TM Binanga dan TM JM adalah
**Rock Phosphate**, sesuai `BR-HRG-03` dan `Review_Anomali_RKAP_2027_2026-11-27.md` §2.5 dan §2.7.

Bukti pendukung dari `data/rkap_excel_2027_baris_anggaran.csv` — tiap baris `Bahan :` berpasangan dengan
baris upah tepat di atasnya, dan kebutuhan saknya sama persis:

| Berkas | Baris | Uraian | Kebutuhan | Tarif |
| :--- | ---: | :--- | ---: | ---: |
| TM BN | r60 | − Memupuk **Dolomit** (0,75 kg/pk) | 71,67 sak | 12.000 |
| TM BN | r61 | Bahan : Dolomit | 71,67 sak | 43.000 |
| TM BN | r62 | − Memupuk **Rock Phospat** (1 kg/pk) | 95,56 sak | 12.000 |
| TM BN | **r63** | Bahan : Dolomit → **Rock Phosphate** | 95,56 sak | **147.500** |
| TM JM | r60 | − Memupuk **Rock Phospat** (1 kg/pk) | 84,2 sak | 12.000 |
| TM JM | **r61** | Bahan : Dolomit → **Rock Phosphate** | 84,2 sak | **147.500** |

Di lembar yang sama, TM BN r51 menulis **"Bahan : Rock phosphate"** dengan tarif **Rp147.500** — nama benar,
harga sama. Jadi yang salah hanya namanya.

**Tidak ada perubahan kode.** Penyelesaiannya adalah pemetaan bahan per baris di layar Impor Excel —
jalur yang memang diminta `ERR-IMP-10`. Aturan khusus di `PengolahanImpor.php` dan contohnya di
`BR-HRG-03` tetap berlaku apa adanya.

**Akibatnya pada rekonsiliasi.** Setelah dipetakan, `ERR-IMP-12` tidak lagi muncul (tarif Rock Phosphate
di berkas itu seragam Rp147.500) dan kedua total kembali ke angka tabel §3 yang sudah disetujui:

| Unit | Pusat biaya | Gladi tanpa pemetaan | Setelah dipetakan | Tabel §3 |
| :--- | :--- | ---: | ---: | ---: |
| BN | TM | −13.354.510 | **−3.368.490** | −3.368.490 |
| JM | TM | −14.209.350 | **−5.410.450** | −5.410.450 |

Selisih yang tersisa **bukan cacat impor**: sel `L61` di TM BN dan `L59` di TM JM diketik tangan
Rp10.272.700, tidak sesuai kebutuhan × harga (71,67 × 43.000 = 3.081.810; 63,15 × 43.000 = 2.715.450).
Angka hitung ulang aplikasi yang benar; Excel yang salah — lihat `issues/Isu_Arsitek_Total_Dolomit_Diketik_Tangan.md`.

**Keputusan yang masih diperlukan**: baris Metsul (`ERR-IMP-03`) — satuan tarif Excel `Kep` versus satuan
harga master `KG`; bagian dari sembilan baris memo seed 6 Des §2. Tidak ada yang perlu diubah pada harga
master: **harga bahan tiap kebun memang diambil dari workbook kebun itu sendiri.**

### Temuan 3 — master kegiatan kosong di produksi (**selesai 8 Des**)

`kegiatan` = **0 baris** di produksi saat gladi dijalankan. Akibatnya kelompok Pemeliharaan TM tidak mendapat pos anggaran dari
master (S2-11), biayanya masuk `belum_terpetakan`, dan unit **tidak pernah berstatus siap** (SRS-33 syarat
7); laci `＋ Kelompok` (S2-06) juga kosong.

Atas instruksi pemilik produk 8 Des, master kegiatan **disusun dari seluruh berkas Excel** dan disortir agar
tidak ada yang ganda: **34 kegiatan** pada 7 pusat biaya. Ejaan yang sama artinya disatukan — `Lain Lain`,
`Lain - Lain`, dan `Lain-lain` menjadi satu. Nama kegiatan harus **unik di seluruh master**, bukan hanya per
pusat biaya (pengimpor menolak kunci yang menunjuk dua baris), sehingga nama yang berulang diberi keterangan
pusat biayanya: `Gaji (TM)`, `Gaji (TBM II)`, `Pemeliharaan Tanaman (TBM III)`, dan seterusnya.

Pos anggaran bawaan diturunkan dengan aturan S2-11 yang sudah ada: TM → A3 untuk pemupukan dan jangkos,
A5 untuk jalan dan parit, A4 selebihnya; PNN → A1, ANG → A2, TBM → C1, BIB → C2, TRN → T. Sebarannya
A1 2 · A2 3 · A3 2 · A4 4 · A5 1 · C1 13 · C2 6 · T 3 — tidak ada yang tanpa pos.

Berkasnya: `Claude outputs/sprint2-s223/master_kegiatan_2027.json`, dimuat dengan

```bash
php artisan rkap:isi-master kegiatan --sebagai=<email ADMIN> --berkas=<jalur json>
```

Berkasnya sengaja **tidak** disimpan di repositori, mengikuti aturan `IsiMasterDasar` bahwa isi master
adalah data milik produk.

#### Dimuat ke produksi 8 Des 2026

Diuji lebih dulu di lingkungan uji (dibuat 34, gagal 0), lalu dijalankan di produksi atas persetujuan
pemilik produk, atas nama ADMIN sungguhan: **`dibuat=34 diubah=0 sudah-ada=0 gagal=0`, total kegiatan 34.**
Master satuan dimuat lebih dulu pada hari yang sama (27 → 30 baris), karena `satuan_basis` merujuknya.

Diperiksa sesudahnya langsung di basis data produksi:

| Pemeriksaan | Hasil |
| :--- | :--- |
| Jumlah baris | 34 |
| `pos_anggaran_default` kosong | 0 |
| Baris nonaktif | 0 |
| `satuan_basis` yang tidak ada di master satuan | 0 |
| Sebaran pusat biaya | ANG 3 · BIB 6 · PNN 2 · TBM2 7 · TBM3 6 · TM 7 · TRN 3 |
| Sebaran pos | A1 2 · A2 3 · A3 2 · A4 4 · A5 1 · C1 13 · C2 6 · T 3 |

Dua catatan penamaan yang disebut sebelumnya diselesaikan begini:

1. **Satuan ternak.** EKOR dan KANDANG kini ada di master (§6B), jadi `Pemeliharaan Ternak` memakai
   `satuan_basis` **EKOR**, bukan LITER. `Lain-lain (Ternak)` tetap **ORANG**: kelompoknya memuat satu
   baris berkandang dan satu baris berorang, dan ORANG lebih masuk akal sebagai basis kelompok serba-ada.
2. **`Pemeliharaan Ternak 82 Ekor` masih membawa jumlah ternak di namanya.** Namanya dibiarkan persis
   seperti itu **dengan sengaja**: pengimpor mencocokkan baris Excel ke kegiatan lewat **nama**, dan tabel
   `kegiatan` tidak punya kolom sinonim. Mengganti namanya sekarang membuat empat baris lembar Ternak
   kehilangan `kegiatan_id`. Kodenya sudah dibersihkan menjadi `TRN-PT`. Nama itu sebaiknya diganti
   bersamaan dengan judul kelompok di workbook — paling wajar saat workbook 2028 disusun.

### Yang gladi ini **belum** buktikan

- **Usulan sub-kategori PDO.** Lingkungan uji memakai `MCP_FAKE` (39 referensi, 0 aturan terpakai), jadi
  angka "belum punya sub-kategori PDO" pada keluaran gladi **tidak mewakili produksi**. Di produksi,
  kontainer API menjangkau `mcp-pdo` lewat `JARINGAN_TAMBAHAN`.
- **Antrean, penjadwal, dan penyimpanan berkas.** Tidak diuji di sini; di server keduanya wajib hidup.
- **Penyimpanan itu sendiri.** Gladi berhenti di validasi; `--simpan` belum pernah dijalankan.

### Cara mengulang gladi

```bash
scp -i ~/.ssh/BPN.pem ubuntu@54.206.23.51:/var/www/rkap.barumun-plantation.com/.rilis/sebelum-<sha>.sql.gz .
```

Lalu buat ulang `rkap_uji`, pulihkan, `php artisan migrate --force`, dan jalankan §4.1. Salinan cadangan
berisi angka biaya sungguhan: simpan di mesin pemilik produk dan hapus setelah selesai.

---

## 6B. Satuan — 19 baris `ERR-IMP-03` dibedah (8 Des 2026)

Diambil dari tabel `impor_temuan` di lingkungan uji sesudah validasi, bukan dari pembacaan Excel.
`ERR-IMP-03` bertingkat **galat**, jadi tidak dapat dikonfirmasi borongan dan memang menahan simpan.
**Tidak satu pun dari 19 baris ini mengubah angka**: `total_hitung` sama persis dengan `total_excel` pada
semuanya. Yang dipersoalkan hanya label satuannya.

Pesannya ternyata **dua perkara berbeda**, meski kodenya sama.

### Perkara A — "Satuan basis atau satuan kebutuhan tidak dikenal" (semula 10 baris → sisa 3)

Tujuh baris cukup diselesaikan dengan **master satuan**, tanpa menyentuh Excel maupun kode. Sudah
dijalankan dan diverifikasi di lingkungan uji 8 Des (`rkap:isi-master satuan --paksa`, `dibuat=3 diubah=3`):

| Teks di Excel | Tindakan | Baris |
| :--- | :--- | ---: |
| `Ekor`, `Goni`, `Kandang` | **satuan baru** EKOR, GONI, KANDANG (GONI bersinonim `BAL`) | 3 (Ternak KP) |
| `Tdn` | sinonim satuan **TANDAN** | 1 (TM KP, Panen r13) |
| `Liter/Ha` | sinonim satuan **LITER** | 2 (TM KP r34, r35) |
| `Kg/Ha` | sinonim satuan **KG** | 1 (TM KP r36) |

Berkasnya ada di `Claude outputs/sprint2-s223/satuan_tambahan_2027.json` di mesin pemilik produk (isi
master bukan bagian repositori). Sesudahnya dry run diulang untuk KP, BN, JM, KP-Ternak: **seluruh total
tetap sama persis** dan perkara A turun dari 10 ke 3 baris. EKOR dan KANDANG sekaligus menutup dua catatan penamaan master kegiatan
(§6A temuan 3).

Tiga baris sisanya memakai kata yang memang **bukan satuan**. Ketiganya sudah diputuskan pemilik produk
8 Des, dan tidak satu pun memerlukan satuan baru:

| Berkas | Baris | Uraian | Satuan di Excel | Usul |
| :--- | ---: | :--- | :--- | :--- |
| TBM II BN | r39 | Premi Poding Semprot | `Premi` | → **ORANG**, lihat keputusan di bawah |
| TM JM | r38 | Premi Poding | `Premi` | → **ORANG** |
| TM KP (Angkutan) | r43 | Minyak Gemuk | `File` | → **KG**, lihat keputusan di bawah |

Angka ketiganya tidak berubah apa pun pilihannya: nilai dihitung dari volume × dosis × rotasi × tarif,
dan kolom satuan tidak ikut dalam rumus.

#### Keputusan pemilik produk, 8 Des — **tidak ada satuan PREMI; premi = upah**

Kedua baris itu memang baris **upah**, bukan baris bahan: `indikasi_bahan: false` dan `bahan_id` kosong.
Data mentahnya sudah menyimpan satuan yang sebenarnya:

| Berkas | Baris | Uraian | `satuan_excel` | `volume_excel` | Kebutuhan | Tarif | Rotasi | Total |
| :--- | ---: | :--- | :--- | ---: | ---: | ---: | ---: | ---: |
| TBM II BN | r39 | Premi Poding Semprot | `kep` | 914,2 | 9,142 | 30.000 | 2 | 548.520 |
| TM JM | r38 | Premi Poding | `kep` | 947,25 | 9,4725 | 30.000 | 2 | 568.350 |

Keterangan di sel TBM II BN menjelaskan angkanya: *"Prestasi ( 30.000 untuk 100 keft/orang )"*. Jadi
914,2 kep ÷ 100 kep per orang = **9,142 orang**, masing-masing Rp30.000. Satuan yang benar adalah
**ORANG**, yang sudah ada di master — tidak perlu satuan baru dan tidak ada angka yang berubah.

Kata `Premi` masuk ke kolom satuan karena `ParserExcel` (baris 500–505) menimpa satuan basis dengan isi
kolom *satuan kebutuhan* ketika rumus Excel memakai kolom Kebutuhan sebagai basis; di lembar ini sel itu
berisi label upah, bukan satuan. **Tindakan**: unit mengubah sel satuan kebutuhan kedua baris itu dari
`Premi` menjadi `Orang`.

#### Keputusan pemilik produk, 8 Des — **Minyak Gemuk bersatuan KG**

Bukan `Pail`. Baris TM KP › RKAP Angkutan r43 selengkapnya:

| Uraian | Satuan | Volume | Kebutuhan | Satuan kebutuhan | Tarif | Rotasi | Total Excel |
| :--- | :--- | ---: | ---: | :--- | ---: | ---: | ---: |
| Minyak Gemuk | `File` | 1 | 20 | Kg | 2.100.000 | 2 | 4.200.000 |

Kolom *satuan kebutuhan* sudah berisi `Kg`, jadi KG tidak perlu ditambahkan ke master. Yang menahan hanya
satuan basisnya, `File`.

**Perhatian untuk unit KP**: mengganti label saja tidak cukup, karena barisnya menjadi tidak konsisten —
tarifnya akan terbaca Rp2.100.000 **per kilogram**. Barisnya perlu ditulis ulang menjadi kuantitas ×
harga satuan, dengan total tetap:

> 20 Kg × **Rp105.000/kg** × 2 rotasi = Rp4.200.000

Minyak Gemuk belum ada di master bahan (26 baris), dan baris ini tidak menuntutnya (`indikasi_bahan:
false`), jadi impor tetap berjalan tanpa itu. Menambahkannya kelak akan membuat harganya ikut
diperbandingkan antar kebun seperti bahan lain.

### Perkara B — "Satuan tarif Excel berbeda dari satuan harga master bahan" (9 baris)

Inilah **sembilan baris** memo seed 6 Des §2. Ini pun terbelah dua.

**B1 — kolom `satuan kebutuhan` di Excel kosong (4 baris).** Bila kolom itu kosong, aplikasi mundur ke
satuan basis — di baris-baris ini `kep` (tangki gendong) — lalu membandingkannya dengan satuan harga master
dan melaporkan beda. Padahal yang dimaksud penyusun memang liter.

| Berkas | Baris | Uraian | Satuan basis | Satuan master | Tarif |
| :--- | ---: | :--- | :--- | :--- | ---: |
| TBM II BN | r36 | − Round up | `kep` | Roundup = LITER | 60.000 |
| TBM II BN | r37 | − Mantab | `kep` | Mantab cair = LITER | 15.000 |
| TBM III KP | r41 | − Round up | `kep` | Roundup = LITER | 60.000 |
| TBM III KP | r42 | − Mantab/Perekat | `kep` | Mantab cair = LITER | 15.000 |

Jalan keluarnya: unit mengisi kolom `satuan kebutuhan` dengan `Liter`. Perlakuan aplikasi terhadap kolom
kosong itu sendiri patut ditinjau — dicatat di `issues/Isu_Arsitek_Satuan_Kebutuhan_Kosong_Dibaca_Beda.md`.

**B2 — satuan di Excel memang berbeda (5 baris).** Harga yang sudah tersimpan dari impor KP yang berhasil
menjadi wasitnya:

| Kebun | Bahan | Satuan | Harga | Sumber |
| :--- | :--- | :--- | ---: | :--- |
| KP | Roundup | LITER | 60.000 | `impor_termahal` |
| KP | Mantab cair | LITER | 15.000 | `impor_termahal` |
| KP | Metsul | **KG** | 45.000 | `impor_termahal` |
| KP | Decis | LITER | 290.000 | `impor_termahal` |

Tarifnya sama persis dengan yang dipakai berkas BN/JM/TBM, hanya labelnya berbeda. Jadi:

| Berkas | Baris | Uraian | Excel | Master | Usul |
| :--- | ---: | :--- | :--- | :--- | :--- |
| TM BN | r33 | − Metsul | `Liter` | **KG** | master benar — Metsul serbuk, dan KP menilainya Rp45.000/KG. Unit membetulkan sel Excel |
| TM JM | r31 | − Metsul | `Liter` | **KG** | sama |
| TBM II BN | r93 | Bahan : Decis | `Kg` | **LITER** | master benar — Decis cairan, KP Rp290.000/LITER. Unit membetulkan sel Excel |
| TM KP | r17 | Bahan : Batu Padas | **`Trip`** | M3 | **master benar**, lihat keputusan di bawah |
| TBM III KP | r17 | Bahan : Batu Padas | **`Trip`** | M3 | sama |

#### Keputusan pemilik produk, 8 Des — **satuan batu padas adalah M3**

Baris `Trip` menggabungkan **pembelian batu padas dan ongkos angkutnya** dalam satu tarif. Itu keliru:
mulai sekarang satuan batu padas adalah **M3**, dan ongkos angkut dibuatkan item tersendiri.

Master tidak perlu diubah — `bahan.satuan_kode` batu padas memang sudah `M3`. Dua berkas lain sudah
menulisnya dengan benar, dan harganya pun sejalan:

| Berkas | Baris | Satuan | Volume | Tarif | Rotasi | Total Excel |
| :--- | ---: | :--- | ---: | ---: | ---: | ---: |
| TM BN | r19 | **M3** | 15 | 150.000 | 1 | 2.250.000 |
| TM JM | r20 | **M3** | 100 | 150.000 | 1 | 15.000.000 |
| TM KP | r17 | `Trip` | 48 | 1.300.000 | 1 | 62.400.000 |
| TBM III KP | r17 | `Trip` | 2 | 1.300.000 | 2 | 5.200.000 |

**Tindakan untuk unit KP** (dua baris, keduanya di bawah kelompok *Pemeliharaan Jalan dan Parit*, induk
*Pemeliharaan Jalan Manual*): pecah tiap baris `Trip` menjadi dua — batu padas dalam **m³** dengan tarif
Rp150.000/m³ seperti BN dan JM, ditambah baris ongkos angkut tersendiri. Berapa m³ yang terkandung dalam
48 trip dan 2 trip hanya unit KP yang tahu; Rp1.300.000 ÷ Rp150.000 ≈ 8,67 m³ tidak dapat dipakai karena
angka itu masih memuat ongkos angkut.

Batu padas belum punya baris `harga_satuan` sama sekali, jadi tidak ada harga tersimpan yang terganggu.

### Yang tersisa sesudah keputusan 8 Des

Ketiga keputusan sudah diambil dan **tidak menyisakan pekerjaan master sama sekali**: tidak ada satuan
PREMI (premi = upah → ORANG), satuan batu padas tetap M3, dan Minyak Gemuk bersatuan KG. Jadi seluruh
sisa `ERR-IMP-03` kini berupa **pembetulan sel di workbook oleh unit**, 12 baris — tidak ada lagi yang
menunggu keputusan:

| # | Pembetulan | Baris | Unit |
| :--- | :--- | ---: | :--- |
| 1 | Isi kolom `satuan kebutuhan` dengan `Liter` pada baris Round up dan Mantab | 4 | BN (TBM II), KP (TBM III) |
| 2 | `Liter` → `Kg` pada baris Metsul | 2 | BN, JM |
| 3 | `Kg` → `Liter` pada baris Decis | 1 | BN (TBM II) |
| 4 | `Premi` → `Orang` pada baris Premi Poding | 2 | BN (TBM II), JM |
| 5 | Pecah baris batu padas `Trip` menjadi m³ + ongkos angkut | 2 | KP |
| 6 | Minyak Gemuk: satuan `File` → `Kg`, dan tulis ulang jadi 20 Kg × Rp105.000 × 2 | 1 | KP |

Butir 5 dan 6 menyentuh isi baris, tetapi tidak mengubah total mana pun: butir 5 memindahkan nilai antar
baris, butir 6 menyatakan ulang angka yang sama sebagai kuantitas × harga satuan. Butir 1–4 tidak
menyentuh angka sama sekali.

Permintaannya sudah disusun lengkap dengan nomor sel di
`handover/Permintaan_Pembetulan_Workbook_RKAP_2027_2026-12-08.md`, siap dikirim ke KP, BN, dan JM
sekalian dengan X-04 (14–18 Des).

---

## 7. Ringkasan: apa yang menghalangi S2-23 hari ini

1. ~~Satuan — 12 baris `ERR-IMP-03`~~ **Selesai 14 Des** — baris-baris itu tidak diimpor (§3A) dan
   `ERR-IMP-03` kini **nol** di semua unit. Unit menginput ulang lewat form; nilai yang dilepas Rp84,77 juta
   (KP 73,61 · BN 10,40 · JM 0,76 juta), 80% di antaranya batu padas.
2. **Gaji & Biaya Umum** — menunggu X-04 (14–18 Des).
3. ~~`ERR-IMP-14`~~ **Selesai 14 Des** — dry run produksi: 0 galat, semua baris terusulkan sendiri (§3A).
4. ~~Gabungkan PR #21~~ **Selesai 14 Des** (`a3645c2`); jalur ternak aktif di produksi. KP-Ternak masih punya 10
   baris `ERR-IMP-14` yang dipilih manusia di layar (§3A).

Tidak satu pun memerlukan perubahan kode. Penghalang yang sudah hilang: **jalur impor unit ternak**,
**persetujuan tabel rekonsiliasi** (§3), **lingkungan uji** (pilihan A, §6A), **identitas baris Dolomit
Rp147.500** → Rock Phosphate (§6A temuan 2, pemetaannya di §4.3), **master satuan** (27 → 30 baris, §6B),
**master kegiatan** (0 → 34 baris di produksi, §6A temuan 3), dan **12 baris bersatuan bermasalah**
(dikeluarkan dari impor, §3A).

**Yang dapat berjalan sekarang.** KP-Ternak angkanya benar (nol selisih) tetapi masih memerlukan 10 pilihan
sub-kategori di layar. KP, BN, dan JM kini tidak lagi
tertahan satuan: dengan salinan kerja (§3A), sisanya hanya pemetaan dua baris Rock Phosphate dan
`ERR-IMP-14` (sudah nol di produksi). Persetujuan **kedua** atas tabel rekonsiliasi revisi §3A masih diperlukan sebelum
`--simpan` di produksi.

> **Permintaan pembetulan workbook tidak berlaku.** `Permintaan_Pembetulan_Workbook_RKAP_2027_2026-12-08.md`
> dibuat 8 Des sebelum keputusan 14 Des; tidak dikirim ke unit.
