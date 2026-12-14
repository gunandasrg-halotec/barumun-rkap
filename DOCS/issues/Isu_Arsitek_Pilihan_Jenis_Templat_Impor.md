# Isu arsitek — Pilihan jenis templat di layar Impor belum ada di mockup

**Tanggal:** 2026-12-14 · **Terkait:** FR-IMP-01, FR-IMP-02, SRS-27, K-12, K-41, S2-23

## Latar
Pengguna bertanya kenapa sebagian pilihan *Jenis templat* tampil abu-abu, dan apa maksud
"Excel kebun 2027 (format lama)". Mockup (`DOCS/design/mockup/index.html`, layar Impor) tidak memuat
dropdown jenis templat, jadi aplikasi menambahkannya tanpa acuan (K-40).

## Perubahan di aplikasi
- Opsi yang tidak dapat dipilih menyebut alasannya di labelnya:
  *templat menyusul (K-12)* untuk Traksi, Investasi & tanam ulang, Head Office;
  *khusus Manajer Keuangan* untuk Gaji & Biaya Umum; *tidak berlaku untuk unit ternak* untuk templat teknis.
- Label "Excel kebun 2027 (format lama)" menjadi "Excel RKAP kebun 2027 — format lama, semua lembar".
- Di bawah dropdown tampil keterangan isi jenis terpilih (untuk format lama: daftar lembar yang dibaca).
- Perbaikan: unit ternak kini dapat memilih Excel kebun 2027 di layar, sesuai `AlurImpor::unggah`
  (diterima sejak 8 Des, lihat `Isu_Impor_Unit_Ternak_Belum_Punya_Jalur_Excel.md`); sebelumnya opsi itu mati.

## Usulan untuk arsitek
Tambahkan dropdown jenis templat beserta alasan opsi nonaktif dan keterangannya ke mockup layar Impor.
