# Isu arsitek — Pilihan jenis templat di layar Impor belum ada di mockup

**Tanggal:** 2026-12-14 · **Terkait:** FR-IMP-01, FR-IMP-02, SRS-27, K-12, K-41, S2-23

## Latar
Pengguna bertanya kenapa sebagian pilihan *Jenis templat* tampil abu-abu, dan apa maksud
"Excel kebun 2027 (format lama)". Mockup (`DOCS/design/mockup/index.html`, layar Impor) tidak memuat
dropdown jenis templat, jadi aplikasi menambahkannya tanpa acuan (K-40).

## Perubahan di aplikasi
- **Impor di layar dilakukan per bagian** (keputusan pemilik produk, 2026-12-14): opsi
  "Excel kebun 2027 (format lama)" dihapus dari dropdown, supaya proses impor singkat dan kesalahan
  cukup diperbaiki di bagian yang salah. API tetap menerima `excel_kebun_2027` untuk perintah migrasi
  `rkap:impor-data-sumber` (S2-23); FR-IMP-02 kini hanya berlaku lewat jalur itu.
- **Areal Statemen tidak lagi ditawarkan** di dropdown impor maupun tab Templat (K-22): blok, luas, dan
  pokok milik Aplikasi Panen, fase dan luas non-tanaman diisi di layar Areal & Kalender. Impor areal hanya
  menghasilkan baris referensi tanpa mengubah `areal_statemen`. Selama isu X-06 terbuka, pengisian 2027
  tetap lewat `rkap:isi-areal`.
- Opsi yang tidak dapat dipilih menyebut alasannya di labelnya:
  *templat menyusul (K-12)* untuk Traksi, Investasi & tanam ulang, Head Office;
  *khusus Manajer Keuangan* untuk Gaji & Biaya Umum; *tidak berlaku untuk unit ternak* untuk templat teknis kebun.
- Di bawah dropdown tampil keterangan isi jenis terpilih.
- Unit ternak kini menerima templat baku **Ternak** (pusat biaya TRN) selain Gaji & Biaya Umum, agar
  tetap dapat mengimpor per bagian tanpa workbook 2027 (`AlurImpor::unggah`).

## Usulan untuk arsitek
Tambahkan dropdown jenis templat (per bagian, tanpa format lama) beserta alasan opsi nonaktif dan keterangannya ke mockup layar Impor; sesuaikan FR-IMP-02/SRS-27 bahwa format lama hanya untuk migrasi lewat perintah.
