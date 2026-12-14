# Isu arsitek — Perubahan kode 2026-12-14 yang perlu disesuaikan di PRD, SRS, dan Mockup

**Tanggal:** 2026-12-14 · **Terkait:** FR-IMP-01/02/08, SRS-04/05/06/27, FR-DAT-08, FR-RKP-15, S2-23, K-12, K-22, K-40, K-41
**Asal:** sesi uji penerimaan impor Produksi KP 2027 bersama pemilik produk. Semua perubahan sudah dirilis ke produksi
kecuali bila disebut lain. Catatan ini **menggantikan** bagian "Perubahan di aplikasi" pada
`Isu_Arsitek_Pilihan_Jenis_Templat_Impor.md` yang menyebut opsi format lama dihapus.

## 1. Layar Impor — jenis templat hanya dua (PR #29, keputusan pemilik produk)
Dropdown **Jenis templat** kini berisi:
- **RKAP Kebun 2027 (Produksi & Biaya)** — `excel_kebun_2027`, bawaan, termasuk unit ternak. Lembar dikenali dari
  nama (`config/impor_excel.php`: Produksi 27, RKAP Pemel TM, TBM I–III, Panen, Angkutan, Bibitan, Ternak,
  Areal Statemen), jadi satu berkas boleh berisi satu bagian atau beberapa.
- **RKAP Kebun 2027 (Biaya Umum)** — `biaya_umum`, format tersendiri, khusus Manajer Keuangan.
- Jenis **HO** akan ditambahkan setelah templat Head Office tersedia (pemilik produk).

Alasan: templat baku "Produksi" membaca header baris 1 dan menolak workbook produksi kebun (blok per tahun, bulan
bertulisan nama). Pengguna cukup menghapus lembar Areal Statemen dan Peta Kebun sebelum mengunggah
(peta membuat berkas 2,3 MB → 21 KB).

**Usulan:** ubah FR-IMP-01/02 dan SRS-27 — impor layar memakai format workbook kebun 2027; templat baku per bagian
(produksi, tm, tbm, rkb, …) tetap diterima API tetapi tidak ditawarkan di dropdown. Perbarui mockup layar Impor
(dropdown dua opsi + keterangan). **Belum selaras:** tab *Templat* masih mengunduh templat baku per bagian;
putuskan apakah diganti contoh workbook 2027.

## 2. Batas ukuran unggah (PR #28, konfigurasi server)
Unggahan 2,3 MB ditolak nginx (HTTP 413, batas bawaan 1 MB) sehingga layar hanya menulis "Layanan RKAP tidak
tersedia."; PHP juga hanya 2 MB. Perbaikan: nginx `client_max_body_size 12m` (diubah manual di server, dicatat di
`infra/deploy/README.md`), PHP `upload_max_filesize=10M`/`post_max_size=12M` (Dockerfile), dan pesan layar
"Berkas terlalu besar…" untuk 413 serta "sedang tidak dapat dihubungi…" untuk 502/503/504.
**Usulan:** cantumkan batas 10 MB per berkas di SRS-27/NFR dan teks bantuan layar Impor.

## 3. Konfirmasi penggantian rencana produksi (FR-IMP-08)
Impor produksi 2027 menghasilkan **12 peringatan** (satu per bulan) "Konfirmasi penggantian rencana produksi unit",
masing-masing dengan tombol Konfirmasi. **Usulan:** konfirmasi massal ("Konfirmasi semua 12 bulan") atau satu
peringatan per unit; sesuaikan FR-IMP-08 dan mockup pratinjau.

## 4. Hari libur 2027 belum ada di Aplikasi Panen — kalender kerja berbeda dengan Excel
Kalender Kerja dihitung API: hari efektif = hari kalender − Minggu − hari libur (`KalenderKerja`), hari libur dibaca
dari tabel `HariLibur` Aplikasi Panen (cache RKAP 24 jam). Tabel itu **kosong untuk 2027**, sehingga total 313 hari
efektif, sedangkan Excel KP 298 (selisih 15 hari besar: Jan 1,5; Feb 6; Mar 6,8,9,10,26; Mei 1,6,20; Jun 1; Agu 14,17;
Des 25). Tabel tidak punya kolom kebun, jadi satu daftar untuk semua unit.
**Usulan:** tetapkan sumber kebenaran hari libur (Aplikasi Panen vs kolom "Hari Besar" workbook), siapa yang
mengisinya tiap tahun, dan tampilkan peringatan di layar Kalender Kerja bila libur tahun itu kosong (FR-DAT-08).

## 5. Layar Produksi & Pendapatan — histori sebagai tabel (PR #30)
Histori produksi tampil sebagai tabel **baris = tahun, kolom = Jan–Des + Total** dalam kartu selebar halaman, agar
bulan yang sama antartahun dapat dibandingkan (permintaan pemilik produk). **Usulan:** perbarui mockup layar
Produksi & Pendapatan dan FR-RKP-09.

## 6. Sesi login bertahan saat halaman dimuat ulang
Sebelumnya token hanya di memori sehingga setiap refresh meminta login ulang. Kini sesi disimpan di
`sessionStorage` tab: bertahan saat refresh; hilang saat tab ditutup, Keluar, atau token kedaluwarsa (8 jam, SRS-05).
Konsekuensi keamanan: token dapat dibaca script halaman bila ada celah XSS. **Usulan:** catat keputusan ini di
SRS-04/SRS-05 (dan NFR keamanan) atau tetapkan alternatif (cookie httpOnly) bila dianggap terlalu longgar.

## 7. Panel Pendapatan lain-lain — alasan tidak dapat diisi
Tombol "Isi pendapatan lain-lain" hanya membuka panel; menambah item dan mengisi nominal hanya untuk
**Manajer Keuangan** pada versi draf/dikembalikan (SRS-06). Peran lain sebelumnya melihat panel kosong tanpa
penjelasan sehingga tombol tampak rusak. Kini panel menyebut alasannya. **Usulan:** tegaskan matriks peran
pendapatan lain-lain di SRS-06 dan, bila perlu, sembunyikan atau ganti label tombol untuk peran tanpa hak ubah di mockup.
