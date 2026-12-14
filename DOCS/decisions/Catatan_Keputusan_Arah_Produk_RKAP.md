# Catatan Keputusan — Arah Produk Aplikasi RKAP

**Tanggal** : 2026-11-26 · **Diputuskan oleh** : Gunanda Siregar (PM / pemilik produk, PT Halotec)
**Menutup** : pertanyaan pembuka di `handover/Konteks_Aplikasi_PDO_untuk_RKAP_2026-11-26.md` §6
**Berdampak pada** : PRD v0.1 (belum terbit) · SRS v0.1 (belum terbit) · SRS Penyempurnaan PDO v0.1 (belum terbit)

## Konteks
Pengajuan dana operasional bulanan di aplikasi PDO seharusnya mengacu ke anggaran tahunan (RKAP), tetapi
aplikasi penyusunan dan pengelolaan RKAP belum ada. Lima keputusan dasar diperlukan sebelum PRD disusun.

## Keputusan

**K-01 — Aplikasi & repositori terpisah, tanpa struktur data ganda.**
RKAP adalah aplikasi web dan repositori tersendiri. Data yang sudah ada di PDO (unit kebun, pengguna/peran,
master biaya, transaksi PDO) **tidak boleh diduplikasi** di RKAP. RKAP mengambilnya lewat API PDO. Endpoint
yang belum ada ditulis sebagai kebutuhan perubahan di dokumen terpisah **SRS Penyempurnaan PDO**.

**K-02 — Cakupan RKAP lengkap.**
Produksi TBS dan pendapatan, biaya (pemeliharaan TM/TBM, panen, angkutan, bibitan, ternak, umum),
investasi/tanam ulang, dan Head Office.

**K-03 — Pengendalian PDO terhadap RKAP sampai level sub-kategori.**
Supaya tidak terlalu kaku, pengecekan PDO terhadap anggaran dilakukan per sub-kategori biaya, bukan per item.

**K-04 — Master biaya PDO boleh dirapikan.**
Usulan perapian master (dan perubahan lain di PDO) ditulis di SRS Penyempurnaan PDO, tidak dikerjakan
langsung di kode PDO tanpa dokumen.

**K-05 — Dua level tampilan anggaran; penyusun & penyetuju.**
- Level 1: nominal. Level 2 (opsional, bila pengguna ingin melihat): rincian perhitungan nominal
  (volume × dosis → kebutuhan × tarif × rotasi).
- **Penyusun:** Manajer Kebun dan Manajer Keuangan.
- **Penyetuju:** Direktur Operasional dan Direktur Keuangan.

## Keputusan lanjutan (2026-11-26, setelah analisis Excel RKAP 2027)

**K-06 — Rumus perhitungan diseragamkan.** Semua baris rincian memakai satu rumus baku (PRD §6). Hasil impor
Excel dihitung ulang dengan rumus ini; selisih terhadap angka Excel dilaporkan.

**K-07 — Harga bahan seragam per kebun, boleh berbeda antar kebun.** Bahan yang sama boleh berharga beda
antar kebun (lokasi). Di dalam satu kebun harga diseragamkan; bila sumber berbeda, dipakai **harga termahal**.

**K-08 — Janji Matogu adalah lokasi ke-2 Kebun Binanga.** ~~JM dikelola tim Binanga. Unit PDO tetap JM, tetapi
untuk keperluan harga dan penyusunan, JM satu kebun dengan BN. Konsekuensinya ada pengelompokan
**Kebun → Unit/Lokasi**: Kota Pinang = {KP}, Binanga = {BN, JM}, Sosa = {SS, SS-RPL}, Head Office = {HO}.~~
**Digantikan K-38 (2026-12-06):** kebun adalah lokasi fisik, bukan kelompok pengelolaan; Janji Matogu adalah
kebun tersendiri.

**K-09 — Data blok, areal statemen, harga satuan, norma dimiliki RKAP.** Data ini belum ada di PDO dan tidak
dipakai PDO, jadi RKAP menjadi pemiliknya tanpa melanggar K-01.

**K-10 — RKH di luar cakupan.** Rencana kerja harian dan laporan panen/perawatan harian dikelola aplikasi
panen & perawatan (AppSheet). RKAP berhenti di level bulanan (RKB).

**K-11 — RKAP diisi lewat impor Excel** agar tidak terjadi salah input. Templat Excel baku disediakan; impor
memvalidasi struktur, menghitung ulang (K-06), menyeragamkan harga (K-07), lalu menampilkan pratinjau.

**K-12 — Bagian yang belum ada di Excel** (pendapatan/harga TBS, gaji staf, biaya umum, traksi, investasi &
tanam ulang, Sosa, Sosa-Replanting, HO) dirancang strukturnya di aplikasi dan templat; Excel-nya menyusul.

## Keputusan lanjutan (2026-11-27, tinjauan PRD v0.1)

**K-13 — Aturan pagu PDO (menutup IS-01).** Usulan PRD v0.1 disetujui: pengecekan kumulatif s.d. bulan
pengajuan per unit × sub-kategori; melampaui pagu s.d. bulan → peringatan + justifikasi wajib yang terlihat di
setiap tahap approval; melampaui anggaran setahun → diblokir sampai ada revisi RKAP. → PRD v0.2 BR-PGU-01–04.

**K-14 — Janji Matogu (menutup IS-06).** PDO JM dikelola Kerani Binanga di bawah pengawasan Asisten Binanga,
tetapi secara anggaran dan biaya JM adalah unit kebun terpisah. → Anggaran, pagu, dan laporan tetap per unit
(JM ≠ BN); ~~pengelompokan Kebun Binanga = {BN, JM} dipakai untuk harga satuan (K-07) dan tim penyusun.~~
**Bagian pengelompokan digantikan K-38 (2026-12-06):** JM adalah kebun tersendiri, sehingga harga satuan dan
harga TBS-nya juga terpisah dari BN. Bagian "anggaran dan biaya per unit" tetap berlaku.
Pengelompokan kebun adalah fakta organisasi atas unit, sehingga dicatat sebagai data **milik PDO** (entitas
kebun baru, bukan `linked_unit_id` yang juga memperluas akses) dan dibaca RKAP — usulan rinci di SRS
Penyempurnaan PDO.

**K-15 — Persetujuan dua direktur paralel (menutup IS-02).** Direktur Operasional dan Direktur Keuangan
menyetujui tanpa urutan; RKAP disahkan setelah keduanya setuju. → PRD BR-APR-02.

**K-16 — Nomor versi hanya naik atas instruksi pemilik produk.** Untuk membatasi jumlah versi, PRD (dan
dokumen normatif lain) disunting di tempat pada versi yang berlaku; perubahan dicatat di tabel Riwayat
dokumen. Versi baru diterbitkan hanya bila Gunanda memintanya.

**K-17 — Tanam ulang adalah proyek berpindah lokasi.** Unit PDO `SS-RPL` adalah PDO untuk proyek replanting
yang tahun 2026 dikerjakan di Sosa; tahun berikutnya kemungkinan di Janji Matogu. → Di RKAP, tanam ulang
dimodelkan sebagai **proyek tanam ulang** per tahun anggaran dengan lokasi (kebun, unit induk, blok, luas),
bukan sebagai unit tetap. Cara PDO mewakili proyek di lokasi baru (unit RPL baru per lokasi atau satu unit
RPL yang dipindah) menjadi isu terbuka IS-10 untuk SRS Penyempurnaan PDO.

**K-18 — Harga TBS per kebun, satu angka setahun.** Asumsi harga TBS ditetapkan untuk satu tahun anggaran dan
berbeda per kebun (bukan per bulan). → PRD BR-PND-01, FR-DAT-09.

**K-19 — Sumber realisasi produksi & pendapatan.** Produksi TBS tercatat di Aplikasi Panen dan di Mekari;
pendapatan tercatat di Mekari, yang sudah tersedia lewat MCP/API. → RKAP membaca realisasi pendapatan dan
produksi terjual dari Mekari Jurnal (sumber utama, sejalan dengan pendapatan) dan produksi panen lapangan dari
Aplikasi Panen sebagai pembanding. Data tetap milik sistem sumbernya. Pemetaan per unit di Mekari = IS-11.

**K-20 — Pengambilan data lewat MCP.** Mekanisme pengambilan data RKAP dari aplikasi lain (PDO, Panen, Mekari)
menggunakan MCP milik aplikasi sumber; SRS wajib merinci tool MCP yang dipakai, dan kebutuhan tool baru ditulis
di SRS perubahan aplikasi pemiliknya. Menyempurnakan K-01 ("endpoint" dibaca sebagai tool MCP). Catatan: produksi
TBS tercatat di Aplikasi Panen (MCP `barumun-panen` tersedia 2026-11-27) dan Mekari.

**K-21 — Lokasi MCP.** Semua MCP (PDO, Panen, Mekari) di-host di AWS, di server yang sama dengan tempat aplikasi
RKAP akan di-deploy. → NFR-10.

**K-22 — Data dasar bersama Aplikasi Panen (menutup IS-13, menyempurnakan K-09).** Blok, hari libur, dan tarif upah
pekerjaan milik Aplikasi Panen; RKAP membacanya lewat MCP. Target produksi milik RKAP; Aplikasi Panen membacanya dari
RKAP. Data dasar di Aplikasi Panen akan disesuaikan dengan data di file Excel RKAP.

**K-23 — Dua versi realisasi pendapatan.** Pendapatan versi Aplikasi Panen (surat pengantar TBS) dan versi Mekari
(nilai riil yang ditransfer pabrik) dicatat terpisah agar keduanya dapat dibandingkan. → PRD BR-PND-02.

**K-24 — WBD tanam ulang: dari PMO sebagai templat, kembali ke PMO sebagai baseline.** Struktur data anggaran
replanting diambil dari aplikasi PMO lewat MCP (saat ini hanya satu proyek: Tanam Ulang Sosa 2026) sebagai
struktur awal. Penyusun RKAP dapat menambah dan menghapus item pekerjaan. Setelah RKAP disahkan, WBD di aplikasi PMO
diimpor dari RKAP, sehingga anggaran yang sudah ditetapkan tidak perlu diunggah atau diinput ulang. → PRD FR-RKP-10,
FR-RKP-14.

**K-25 — Head Office hanya dikendalikan dari sisi biaya.** HO bukan unit penghasil pendapatan. Di semua halaman,
saat menampilkan rincian HO, informasi pendapatan (produksi, pendapatan, Rp/kg, HPP) dan selisih pendapatan − biaya
(surplus/minus, posisi cash, profit/loss) tidak ditampilkan; yang dijaga hanya anggaran vs realisasi biaya. Pada
tampilan konsolidasi (Semua/Dasbor), biaya HO tetap ikut dikurangkan dari pendapatan perusahaan. → PRD BR-HO-01,
BR-HIT-07, FR-LAP-07.

**K-26 — Templat gaji staf & biaya umum kebun.** Templat resmi = `data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx`
(15 kelompok, item per baris, bulan sebagai kolom). Item diisi nominal per bulan — tidak memakai volume × tarif —
sehingga THR, bonus, dan PBB diisi di bulan jatuhnya. Kelompok 1–2 = pusat biaya Gaji staf & karyawan kebun, 3–15 =
Biaya umum. Kelompok yang belum punya sub-kategori PDO yang tepat dirapikan lewat SRS Penyempurnaan PDO. → PRD
FR-RKP-11, BR-HIT-08, BR-FAS-01, FR-IMP-01, Lampiran A, IS-14.

**K-27 — Templat biaya umum berlaku untuk semua kebun; PRD ditetapkan v1.0 (2026-11-27).** Templat K-26 dipakai
KP, BN, JM, dan SS. Pemilik produk menetapkan PRD sebagai baseline v1.0 dan meminta SRS RKAP serta SRS
Penyempurnaan PDO disusun dari baseline itu.

## Konsekuensi
- Struktur `DOCS/specs/` memuat dua SRS: SRS RKAP dan SRS Penyempurnaan PDO (lihat `README.md`).
- Peran **Direktur Operasional** belum ada di PDO (`roles` hanya `DIREKTUR_KEUANGAN`). Karena peran/pengguna
  dimiliki PDO (K-01), penambahan peran ini masuk SRS Penyempurnaan PDO.
- Sub-kategori PDO harus bisa dipetakan ke struktur kegiatan RKAP; karena itu perapian master (K-04) menjadi
  prasyarat pengendalian (K-03).

## Keputusan dari review kepatuhan kode (2026-12-02)

Sumber: `issues/Review_Kepatuhan_Kode_2026-12-02.md` (KP-01..KP-15). Dokumen disunting di tempat pada versi v1.0 (K-16).

**K-28 — Akses dan kontrak umum.** STAFF_KEUANGAN dan STAFF_PURCHASING melihat RKAP dan serapan **semua unit**
(KP-03). Endpoint yang dibuat di luar SRS disahkan: daftar tahun, daftar versi, riwayat/unduh/batal batch impor,
status/unduh ekspor, buka ulang & tutup periode realisasi, `/internal/versi` (KP-01). Kode galat umum
`ERR-HTTP-<status>` disahkan (KP-02). Penyegaran peran per jam memakai endpoint PDO baru `PDO-API-08`; sampai
tersedia, sesi ditutup setelah 60 menit dan pengguna login ulang (KP-04). → PRD §4; SRS-05/06, §5, §12; SRS PDO.

**K-29 — Tampilan dan perhitungan.** Dasbor memakai versi Berlaku; bila belum ada, penyusun & penyetuju melihat Draf
terakhir berlabel *Draf — belum disahkan* (KP-05). Anggaran item WBD tanam ulang dibagi rata dari bulan rencana mulai
s.d. selesai (KP-06). Penolakan RKAP → status *Dikembalikan*; banding lintas tahun dicocokkan per kegiatan/bahan,
baris tanpa pasangan tampil sebagai tambah/hapus (KP-11). IS-12 ditutup: realisasi tanam ulang dari PMO dan unit
RPL dikecualikan dari realisasi PDO (KP-14). → PRD BR-APR-03, BR-FAS-01 (f), FR-LAP-01, IS-12; SRS CALC-05/08/09,
API-60, SRS-30.

**K-30 — Impor Excel.** Areal dalam berkas tidak disimpan; histori produksi disimpan; rencana produksi dan RKB
menimpa Draf setelah konfirmasi (KP-07). Ambang anomali harga = ambang kewajaran (default 20%); berkas tanpa fasing →
rata; penyeragaman harga hanya pada versi Draf/Dikembalikan; sub-kategori PDO yang tidak pasti dipilih penyusun
(KP-08). Uji acuan memakai checkpoint kebutuhan; 14 baris Excel yang selisih dikonfirmasi tim Barumun (KP-09). →
PRD FR-IMP-05/06/08; SRS-12, SRS-29a.

**K-31 — Data dasar.** Luas/pokok dari Panen disimpan hanya sebagai snapshot; fase blok ditetapkan penyusun (tanpa
kenaikan otomatis); ancak tidak dikelola di RKAP; ADMIN mengelola master kegiatan, bahan, dan satuan (KP-10). → PRD §4,
FR-DAT-03; SRS-06, ENT-15.

**K-32 — Periode realisasi, MCP, dan mockup.** Manajer Keuangan dapat membuka ulang dan menutup kembali periode
realisasi; periode yang dibuka manual tidak ditutup otomatis; biaya PDO yang pusat biayanya tidak pasti tampil di
baris "Belum terpetakan" (KP-12). Server MCP PDO, Panen, PMO, Mekari sudah berjalan di server AWS yang sama — yang
dibutuhkan hanya **tool tambahan** di server tersebut, bukan server baru (KP-15). Mockup v0.1 diselaraskan (KP-13). →
PRD BR-PND-02, §10; SRS-21, SRS-30, API-68/69.

**K-33 — Pendapatan Mekari per unit lewat akun (IS-11 ditutup, 2026-12-02).** Mekari adalah satu sistem keuangan;
setiap **unit kebun** memiliki **akun pendapatan sendiri** — BN dan JM dipisahkan. Realisasi pendapatan versi transfer
per unit diambil dari mutasi akun pendapatan unit tersebut per bulan; nilai kebun = jumlah unit anggotanya. Pemetaan
unit ↔ akun dilakukan sekali oleh Admin/Manajer Keuangan. → PRD IS-11, §10; SRS ENT-32, MCP-13.

**K-34 — BN dan JM terpisah secara anggaran (2026-12-02).** BN dan JM dikelola satu tim (Kebun Binanga), tetapi
anggaran pendapatan, anggaran biaya, serta realisasi keduanya **selalu terpisah per unit** — termasuk pendapatan Mekari
(akun per unit, K-33) dan pagu PDO. Laporan Anggaran & Realisasi menyediakan filter per unit; angka BN dan JM hanya
dijumlahkan pada ~~tampilan kebun Binanga dan~~ konsolidasi. ~~Yang dipakai bersama hanya daftar harga satuan kebun
dan harga TBS kebun (K-07, K-18).~~ **Digantikan sebagian oleh K-38 (2026-12-06):** BN dan JM adalah kebun yang
berbeda, sehingga tidak ada lagi yang dipakai bersama — daftar harga satuan dan harga TBS pun terpisah, dan
keduanya hanya bertemu di konsolidasi. Pemisahan anggaran, realisasi, dan pagu per unit tetap berlaku.
→ PRD §5 (Unit), FR-LAP-07; SRS API-63, SRS-30.

**K-35 — Struktur pos anggaran OPEX/CAPEX (2026-12-04).** Anggaran tahunan dibaca dalam struktur baku kebun penjual
TBS tanpa PKS: Asumsi → Pendapatan (penjualan TBS, pendapatan lain-lain, ternak) → OPEX (biaya produksi kebun A1 panen,
A2 angkut, A3 pemupukan, A4 pemeliharaan tanaman, A5 infrastruktur, A6 biaya umum kebun; ternak; G&A Head Office termasuk
bunga) → CAPEX (TBM, bibitan, tanam ulang, investasi non-tanaman) → KPI. Keputusan pemilik produk:
(1) **pemeliharaan TBM, bibitan, dan tanam ulang adalah CAPEX** dan tidak muncul di laba rugi;
(2) harga pokok dua angka — **HPP lapangan** (definisi lama) dan **COP kebun** (A1–A6 ÷ kg) sebagai KPI utama;
(3) pemupukan, pemeliharaan tanaman, dan infrastruktur dipisah lewat **pos anggaran per kelompok kegiatan**, tanpa
mengubah cara kebun mengisi; templat biaya umum kelompok 4–6 masuk infrastruktur;
(4) **Ternak menjadi unit usaha tersendiri** dengan anggaran pendapatan dan biaya sendiri (sejalan dengan PDO yang
sudah punya PDO ternak sendiri), masuk OPEX;
(5) ditambah **pendapatan lain-lain**, **investasi non-tanaman**, dan **beban bunga & bank**.
Struktur disajikan sebagai halaman Anggaran Tahunan, bukan buku RKAP. CAPEX tetap mengurangi posisi cash.
→ PRD §3, §5, BR-HIT-05/06/07, BR-STR-01/02, BR-TRK-01, FR-RKP-01/12/15/16, FR-VAL-01, FR-LAP-01/07/08, IS-15–17.

**K-36 — Unit ternak dan sumber realisasi pendapatan (2026-12-04).** (1) Unit usaha ternak di PDO adalah **`KP-Ternak`**
(IS-15 ditutup). (2) **Semua realisasi pendapatan bersumber dari Mekari**: PDO adalah aplikasi pengajuan anggaran
bulanan dan pencatatan realisasi biaya, dan tidak mencatat pendapatan. Realisasi penjualan TBS versi transfer,
pendapatan lain-lain, pendapatan ternak, serta beban bunga & bank diambil dari mutasi akun Mekari yang dipetakan ke
unit dan pos anggaran (perluasan K-33; IS-17 ditutup). → PRD BR-TRK-01, §10, IS-15, IS-17; SRS ENT-30, ENT-32, MCP-13/14,
SRS-30.

**K-37 — KPI potongan sortasi dan harga bersih (2026-12-04).** Kedua KPI dipakai di halaman Anggaran Tahunan
(IS-16 ditutup). Kebun tidak memiliki timbangan; seluruh berat (bruto, tara, potongan, netto) dan harga berasal dari
**surat pengantar (SP) yang diterbitkan PKS** dan dicatat di Aplikasi Panen. Potongan sortasi % = potongan ÷ (bruto −
tara); harga bersih = (pendapatan TBS − biaya angkut A2) ÷ berat dikirim. Anggaran memakai **target potongan sortasi**
per kebun di asumsi tahunan. Tool Panen `get_realisasi_bulanan` ditambah field berat kirim dan potongan.
→ PRD BR-STR-02, FR-DAT-09, §10, IS-16; SRS ENT-14, MCP-08, SRS-37; SRS Tool MCP Panen PNN-T-04.

## Keputusan lanjutan (2026-12-06)

**K-38 — Kebun adalah lokasi fisik yang memiliki anggaran sendiri (menutup X-04, mengganti K-08).**
Pemilik produk menetapkan satu definisi yang memimpin seluruh dokumen: **kebun = lokasi fisik**, dan tiap kebun
memiliki anggarannya sendiri. Kesamaan pengelola — satu Asisten Kebun atau satu Kerani menangani dua lokasi —
adalah penugasan orang dan **tidak** membentuk kebun. Definisi lama ("kelompok pengelolaan: satu tim kebun dan
satu daftar harga satuan") dicabut.

Akibatnya:

1. **Janji Matogu adalah kebun tersendiri**, bukan lokasi ke-2 Kebun Binanga. Pemetaan kebun → unit menjadi:

   | Kebun | Unit |
   | :--- | :--- |
   | Kota Pinang (`KP`) | `KP`, `KP-Ternak` |
   | Binanga (`BN`) | `BN` |
   | Janji Matogu (`JM`) | `JM` |
   | Sosa (`SS`) | `SS`, `SS-RPL` |
   | Head Office (`HO`) | `HO` |

2. **Unit usaha di dalam satu lokasi ikut kebun lokasinya, walau anggarannya sendiri.** `KP-Ternak` adalah unit
   usaha ternak di dalam Kebun Kota Pinang dengan anggaran pendapatan dan biaya sendiri (K-35 butir 4, K-36);
   ia tetap unit anggaran terpisah, tetapi kebunnya Kota Pinang. Aturan yang sama berlaku untuk proyek tanam
   ulang, yang memang sudah mengikuti kebun lokasinya (K-17): `SS-RPL` ada di Kebun Sosa.

3. **Harga TBS boleh berbeda antara BN dan JM** (K-18 tidak berubah: satu angka setahun per kebun — kini JM
   punya angkanya sendiri).

4. **Daftar harga satuan BN dan JM terpisah** (K-07 tidak berubah: seragam di dalam satu kebun, boleh berbeda
   antar kebun). Penyeragaman harga termahal saat impor (BR-HRG-02) karena itu berjalan di dalam BN saja dan di
   dalam JM saja — tidak lagi menggabungkan keduanya.

5. **Tidak ada lagi yang dipakai bersama BN dan JM.** Keduanya hanya bertemu di konsolidasi.

6. **Kebun yang beranggotakan lebih dari satu unit kini Kota Pinang dan Sosa**, bukan Binanga. Rincian per unit
   di dalam kebun (FR-LAP-07) dan tab Excel per kebun (FR-LAP-08) tetap ada, hanya contohnya berubah.

Yang **tidak** berubah: anggaran, realisasi, dan pagu PDO tetap per unit (K-14, K-34); hak akses PDO tetap per
unit lewat `linked_unit_id` — pengelompokan kebun bukan aturan akses; dan penugasan orang tetap seperti sekarang
(Kerani/Asisten Binanga menangani JM lewat akun unit masing-masing).

Secara teknis RKAP tidak berubah skemanya: `harga_satuan`, `asumsi_tahunan` (`harga_tbs`,
`target_potongan_sortasi`), dan `rkap_unit.kebun_kode` sudah memakai `kebun_kode` yang dibaca dari `estates`
milik PDO — yang berubah hanya isi datanya.

→ PRD §5 (Kebun, Unit), FR-LAP-07, FR-LAP-08, §10 butir 6; SRS RKAP (tanpa perubahan skema); SRS Penyempurnaan
PDO §3 (PDO-KBN-01), §8 butir 2, §10 IS-PDO-01; SRS Tool MCP PDO §5; mockup; `issues/Isu_Uji_Penerimaan_List_Estates_BN_JM.md` (X-04 ditutup).

---

**K-39 — Manajer Keuangan dapat menyambungkan sub-kategori PDO ke anggaran pada versi Berlaku (2026-12-06).**

Pemilik produk memilih **blokir** untuk sub-kategori PDO tanpa pagu (FR-PDO-05, BR-PGU-03 tetap berlaku), dengan
syarat ada jalan keluar yang cepat. Dua skenario yang disebut pemilik produk:

1. Kerani ingin mengajukan anggaran untuk biaya yang **item PDO-nya belum ada**. Manajer Keuangan membuat item
   PDO baru di aplikasi PDO, lalu menyambungkan sub-kategori item itu ke anggaran di RKAP.
2. Kerani mengajukan untuk **item PDO yang sudah ada**, lalu muncul galat "belum memiliki anggaran". Manajer
   Keuangan menyambungkan sub-kategori item itu ke anggaran di RKAP.

Keduanya adalah tindakan yang sama: **memindahkan sub-kategori PDO sebuah baris anggaran RKAP** pada versi yang
sedang *Berlaku*. Sebelum keputusan ini tidak ada jalan untuk melakukannya — versi *Berlaku* terkunci
(`ERR-RKP-01`), sehingga satu salah petakan menuntut revisi RKAP penuh lewat dua direktur.

Yang berubah: layar baru **Pemetaan Sub-kategori PDO** untuk Manajer Keuangan (FR-PDO-06), bekerja pada versi
*Berlaku*, memindahkan `subkategori_ref` baris anggaran dan menghitung ulang pagu seketika.

Yang **tidak** berubah, dan menjadi batas tindakan ini (BR-PGU-05):

- Nilai anggaran tidak bertambah atau berkurang. Total anggaran unit per bulan sebelum dan sesudah wajib sama
  persis; bila tidak, perubahan dibatalkan. Pemetaan tidak pernah menciptakan uang.
- Biaya yang memang **tidak dianggarkan** tetap menuntut **revisi RKAP** (BR-REV-01). Layar ini mengarahkan ke
  sana, bukan membuat pagu baru. Tanpa batas ini, blokir FR-PDO-05 tidak ada artinya.
- Pagu yang sudah disimpan bersama PDO yang terlanjur diajukan tidak ikut berubah (BR-PGU-04), sehingga PDO yang
  sudah lolos tidak pernah menjadi melampaui secara surut.
- Rantai persetujuan RKAP tidak disentuh. Tindakan ini boleh tanpa persetujuan justru karena angkanya tetap;
  gantinya, setiap perubahan beralasan wajib, tercatat di audit, dan muncul di perbandingan versi (BR-REV-02).

→ PRD FR-PDO-06, BR-PGU-05; mockup layar *Pemetaan Sub-kategori PDO*; SRS RKAP (API & layar baru, ENT-07 pada
versi Berlaku, CALC pagu dihitung ulang).

## Keputusan lanjutan (2026-12-07)

**K-40 — Mockup menjadi acuan utama; sesi perencanaan terpisah dari sesi coding (2026-12-07).**

Ditetapkan pemilik produk.

1. **Mockup leading.** Setiap perubahan perilaku atau tampilan dimulai dari **mockup**
   (`design/mockup/index.html`), lalu **PRD dan SRS disesuaikan mengikuti mockup**. Bila mockup dan PRD/SRS
   berbeda, PRD/SRS yang diselaraskan ke mockup. SRS tetap menjadi acuan detail teknis yang tidak tergambar di
   mockup (entitas, API, galat, rumus), tetapi tidak boleh bertentangan dengan mockup.
2. **Sesi perencanaan (Claude chat / Cowork) = arsitek, bukan coding.** Sesi ini menganalisis, mencatat temuan
   ke backlog dan `issues/`, menyunting **mockup**, lalu menyelaraskan PRD/SRS. Sesi ini tidak mengubah kode
   aplikasi (`apps/`, `infra/`, CI). Satu-satunya kode yang boleh disunting sesi perencanaan adalah kode mockup.
3. **Coding aplikasi hanya oleh Claude Code** di repo `barumun-rkap`, mengikuti mockup, PRD, SRS, dan backlog
   yang telah disetujui pemilik produk.
4. Temuan yang muncul dalam diskusi dicatat ke **backlog sprint**, tidak langsung diperbaiki.

Alur baru: temuan → backlog + `issues/` → **ubah mockup → sesuaikan PRD & SRS** → persetujuan pemilik produk →
Claude Code → review PR.

→ Mengganti urutan "PRD → Mockup → SRS" (`DOCS/CLAUDE.md` butir 2, `README.md` §1 & §3 butir 5) dan NFR-09
"`issues/` → revisi PRD/Mockup/SRS → kode". Disunting di tempat: PRD NFR-09, SRS (aturan keselarasan & NFR-09),
`DOCS/CLAUDE.md`, `DOCS/README.md`, panduan agen, `AGENTS.md`, `README.md` repo. Versi tidak naik (K-16).

**K-41 — Templat Gaji & Biaya Umum untuk unit ternak; harga TBS hanya untuk unit penghasil TBS; nama menu (2026-12-07).**

Ditetapkan pemilik produk; mockup diubah lebih dulu, PRD/SRS menyesuaikan (K-40).

1. **Templat RKAP Biaya Umum** (15 kelompok, nominal per bulan) berlaku untuk **KP, KP-Ternak, BN, JM, dan SS**.
   Untuk unit ternak, kelompok 1–2 masuk pusat biaya *Gaji staf & karyawan* (`GSK`) dan 3–15 *Biaya umum* (`BUM`)
   unit ternak, keduanya pos anggaran **T** (OPEX ternak), bukan A6. **Format templat HO belum ada** (K-12 tetap).
2. **Harga TBS hanya untuk unit penghasil TBS.** Head Office (tidak memproduksi TBS), unit ternak `KP-Ternak`
   (usaha ternak sapi di Kebun KP), dan unit proyek tanam ulang (`SS-RPL`, unit PDO proyek replanting) tidak
   memerlukan harga TBS maupun target potongan sortasi. Tabel harga TBS hanya menampilkan kebun yang memiliki
   unit penghasil TBS, dengan kolom unit berisi unit penghasil TBS saja.
3. Menu **Kalender & Asumsi** berganti nama menjadi **Kalender Kerja & Asumsi Data Keuangan**.

→ Mockup (`#/umum/<unit>`, `#/kalender`, menu), PRD (FR-RKP-11, BR-TRK-01, BR-PND-01, FR-DAT-09, NFR-11), SRS RKAP
(SRS-04, SRS-09, SRS-09a, API-16) disunting di tempat. Versi tidak naik (K-16).

**K-42 — Kelompok kegiatan dapat ditambah lewat form, dipilih dari master kegiatan (2026-12-07).**

Ditetapkan pemilik produk; mockup diubah lebih dulu (K-40). Impor Excel hanya untuk data awal; seluruh anggaran
pendapatan dan biaya tetap dapat disusun lewat form.

1. Penyusun (Manajer Keuangan, Manajer Kebun) pada versi Draf/Dikembalikan dapat **menambah kelompok kegiatan** di
   setiap pusat biaya ber-rincian (bukan `GSK`/`BUM` yang memakai templat, bukan `INV`/WBD, bukan pusat biaya
   nominal bulanan) dengan **memilih dari master kegiatan** pusat biaya itu (Data Dasar › Kegiatan, Bahan &
   Satuan). **Nama bebas tidak diizinkan**; kegiatan yang belum ada diminta ke ADMIN untuk ditambahkan ke master.
2. Pos anggaran kelompok = `kegiatan.pos_anggaran_default` (SRS-09a); ADMIN tetap dapat mengubahnya lewat API-71.
3. Satu kegiatan master hanya sekali per pusat biaya unit. Kelompok yang masih berisi baris rincian tidak dapat
   dihapus.

→ Mockup `#/unit` (tombol ＋ Kelompok, drawer pilihan master, kelompok kosong + ＋ Tambah rincian), PRD FR-RKP-04,
SRS ENT-06, API-72, ERR-RKP-05 disunting di tempat. Versi tidak naik (K-16).

**K-43 — UMK, faktor upah mandor, dan kenaikan upah tidak dihitung di RKAP (2026-12-07).**

Ditetapkan pemilik produk. Ketiga angka itu dipakai di **kertas kerja (Excel)**; yang dimasukkan ke RKAP adalah
**angka hasil perhitungannya** (mis. tarif gaji mandor per bulan sebagai tarif baris rincian). RKAP tidak
melakukan perhitungan tersebut.

- Isian **UMK**, **faktor upah mandor**, dan **kenaikan upah** dihapus dari layar *Kalender Kerja & Asumsi Data
  Keuangan* dan dari asumsi tahunan (ENT-14); baris harga satuan "UMK × 110% (mandor)" dihapus dari daftar harga.
- Tarif upah mandor/karyawan bulanan diisi sebagai **tarif baris** (hasil kertas kerja), lewat impor atau form.
- Upah HK dan tarif pekerjaan tetap dibaca dari Aplikasi Panen (K-22).

→ Mockup `#/kalender`, `#/harga`; PRD (peran Manajer Keuangan, BR-HRG-01, FR-DAT-06, FR-DAT-09); SRS ENT-14 disunting
di tempat. Versi tidak naik (K-16).

**K-44 — TBM I Sosa dianggarkan di unit SS; proyek SS-RPL berakhir 31 Desember 2026 (2026-12-14).**

Ditetapkan pemilik produk.

1. Pemeliharaan **TBM I** Sosa (blok tanam 2026, 30 ha) dan **pemeliharaan kacangan** (mucuna) di areal itu dianggarkan
   di **unit SS**, pusat biaya Pemeliharaan TBM I (CAPEX, pos C1), bukan di proyek SS-RPL.
2. **Proyek tanam ulang SS-RPL berakhir 31 Desember 2026.** RKAP 2027 tidak memuat anggaran SS-RPL.
3. Berkas RKAP Sosa 2027 (Produksi, TM, TBM I) memakai templat kebun yang sama dengan KP, BN, dan JM. Hasil
   pemeriksaan berkas Sosa 14 Des 2026 (penghambat impor, kesalahan rumus, biaya salah tempat) dicatat di backlog
   Sprint 2 S2-25.

→ Tidak mengubah mockup, PRD, atau SRS: unit SS sudah memiliki pusat biaya TBM I (SRS-09), dan aturan unit penghasil
TBS (K-41) tetap. Versi tidak naik (K-16).
