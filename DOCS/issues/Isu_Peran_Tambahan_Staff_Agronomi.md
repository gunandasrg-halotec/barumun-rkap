# Isu: Peran tambahan RKAP "Staff Agronomi"

Tanggal: 2026-12-14 · Keputusan pemilik produk (thread proyek, 2026-12-14)

## Keputusan
- Staff Agronomi tidak ada di PDO tetapi dibutuhkan di RKAP.
- Login tetap memakai akun PDO. Admin RKAP menetapkan peran tambahan per email akun PDO beserta unitnya.
- Wewenang: sama dengan Manajer Kebun kecuali memberi persetujuan — menyusun dan mengimpor anggaran
  (produksi dan biaya), mengusulkan revisi, mengisi Blok & Areal, RKB, dan norma, pada unit yang ditetapkan.
  Tidak dapat mengajukan, menyetujui/menolak, mengubah harga/asumsi, atau mengelola pengguna.

## Implementasi
- Tabel `peran_rkap` (email, nama, peran, unit_refs); `Peran::StaffAgronomi`, `Peran::PERAN_TAMBAHAN_RKAP`.
- `Otentikasi::terapkanPeranRkap()` dipakai saat login dan penyegaran cakupan (PDO dan fake). Akun PDO
  nonaktif tetap ditolak. Mengubah/mencabut peran tambahan mencabut token sesi pengguna itu.
- API Admin: `GET/PUT /pengguna-rkap`, `DELETE /pengguna-rkap/{id}` (aksi `pengguna`, hanya ADMIN), tercatat
  di audit_log. Unit divalidasi terhadap `list_units` dan K-44 (SS-RPL ditolak).
- Web: menu *Pengguna RKAP* (grup Integrasi, hanya Admin).

## Perbedaan dengan dokumen (untuk sesi perencanaan, K-40)
- SRS §ruang lingkup menyatakan manajemen pengguna di luar RKAP; PRD §4 dan SRS-06 belum memuat Staff
  Agronomi; mockup belum memuat layar Pengguna RKAP. Perlu disesuaikan.
- Cakupan unit Staff Agronomi ditetapkan Admin RKAP (tidak lintas unit seperti Manajer Kebun).
