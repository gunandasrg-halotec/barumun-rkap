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
| 4 | **Master satuan** terisi | ❓ **belum dipastikan** — tidak ada seeder di repositori; diisi lewat `rkap:isi-master satuan --berkas=<json>`, dan berkas JSON-nya sengaja **tidak disimpan di repositori** | Pemilik produk / ADMIN |
| 5 | **Master bahan** terisi | ❓ sama seperti (4). Tanpa ini setiap baris bahan berhenti di `ERR-IMP-10` | Pemilik produk / ADMIN |
| 6 | **Master kegiatan** terisi (+ `pos_anggaran_default`) | ❓ sama seperti (4). Tanpa ini kelompok tidak punya pos dan unit tidak pernah *siap* (SRS-33 syarat 7) | Pemilik produk / ADMIN |
| 7 | Sembilan baris "satuan tarif Excel ≠ satuan harga master" diputuskan | ❓ **menunggu keputusan** — lihat memo seed 6 Des §2 (Round up, Mantab, Metsul, Decis, …) | Pemilik produk |
| 8 | Referensi sub-kategori PDO aktif | ❓ di lokal hanya 39 referensi dan **0 aturan** yang terpakai; di staging/produksi harus memakai PDO sungguhan (bukan `MCP_FAKE`) | Tim PDO / ADMIN |
| 9 | Pengguna `--sebagai` sungguhan yang pernah masuk | ❓ wajib Manajer Keuangan di lingkungan tujuan; **tidak boleh pengguna sintetis** (ENT-02) | Pemilik produk |
| 10 | Tahun 2027 terbuka dan versi v0 ada di lingkungan tujuan | ✅ ada di produksi menurut memo seed | — |
| 11 | **Templat Gaji & Biaya Umum terisi (X-04)** | ⏳ dijadwalkan 14–18 Des; berkas di `DOCS/data` masih kosong | Unit KP, KP-Ternak, BN, JM, SS |
| 12 | Jalur impor untuk unit **ternak** | ✅ **selesai 8 Des** — `excel_kebun_2027` kini diterima unit ternak; lihat `issues/Isu_Impor_Unit_Ternak_Belum_Punya_Jalur_Excel.md` §Keputusan | — |

Prasyarat 4–9 adalah yang membuat angka di lokal tidak mewakili staging: dry run lokal menghasilkan ratusan
`ERR-IMP-03`/`ERR-IMP-10` yang **tidak** akan muncul bila masternya terisi.

---

## 3. Tabel rekonsiliasi untuk disetujui (kriteria penerimaan 2)

Diverifikasi ulang 8 Des 2026 dengan dry run lokal pada `main`; angkanya identik dengan Handover Sprint 2 §3C,
dan tercakup uji acuan `ParserExcelTest`.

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

Empat baris Dolomit (§3) akan muncul sebagai `ERR-IMP-13` dan menunggu keputusan: terima angka hitung ulang,
atau perbaiki Excel lebih dulu.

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

## 7. Ringkasan: apa yang menghalangi S2-23 hari ini

1. **Lingkungan uji** — staging tidak ada; menunggu keputusan atas pilihan A/B/C di §6.
2. **Master satuan/bahan/kegiatan** — berkas JSON-nya tidak ada di repositori. Teratasi sendiri oleh
   pilihan A, karena masternya ikut dalam cadangan produksi.
3. **Sembilan baris satuan tarif** (memo seed 6 Des §2) — menunggu keputusan.
4. **Gaji & Biaya Umum** — menunggu X-04 (14–18 Des).

Tidak satu pun memerlukan perubahan kode. Dua penghalang sudah hilang: **jalur impor unit ternak** selesai
8 Des, dan **persetujuan tabel rekonsiliasi** diberikan 8 Des (§3).

Butir 3 adalah yang paling menentukan setelah butir 1: sembilan baris itu memblokir penyimpanan karena
nilainya ikut berubah, dan keputusannya tidak dapat diambil oleh sesi ini.
