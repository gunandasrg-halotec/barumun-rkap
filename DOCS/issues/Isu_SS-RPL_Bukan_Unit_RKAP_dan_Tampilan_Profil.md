# Isu: SS-RPL bukan unit RKAP, dan kode unit di bawah nama pengguna

Tanggal: 2026-12-14 · Dasar: K-44, permintaan pemilik produk 2026-12-14

## 1. SS-RPL tidak dipakai sebagai unit RKAP

SS-RPL adalah proyek tanam ulang Sosa yang berakhir 31 Des 2026. Unit ini tetap aktif di PDO, tetapi
tidak lagi ditawarkan di RKAP:

- `UnitRkap::BUKAN_UNIT_RKAP` (API) dan `BUKAN_UNIT_RKAP` di `apps/web/src/unit.ts` memuat `SS-RPL`.
- `GET /referensi/unit` menyaring SS-RPL dari daftar unit dan anggota kebun, sehingga semua dropdown
  (Blok & Areal, Harga Satuan, Kalender, Arus Kas, Laporan, unit PDO pengendali proyek) tidak memuatnya.
- Pembuatan versi v0 melewati SS-RPL (sebelumnya sudah lewat aturan akhiran `-RPL`).

Perbedaan dengan dokumen: K-38 dan PRD masih menulis kebun Sosa = {SS, SS-RPL}. Perlu disunting oleh
sesi perencanaan (K-40), termasuk mockup.

Proyek tanam ulang berikutnya (mis. JM) tetap dibuat di RKAP sebagai proyek (`RPL-27`) dan tidak terkena
penyaringan ini.

## 2. UUID unit di bawah nama pengguna

Profil (API-03) membawa `unit` berisi UUID unit PDO, dan sidebar menampilkannya mentah. Perbaikan di web:

- peran berakses semua unit (Manajer Kebun, Manajer Keuangan, direksi, Admin, Staff Keuangan/Purchasing)
  ditampilkan `Unit: semua unit`;
- peran terikat unit ditampilkan kode unitnya (mis. `Unit: KP`) dari `/referensi/unit`, tanpa SS-RPL.

Kontrak API-03 tidak berubah.
