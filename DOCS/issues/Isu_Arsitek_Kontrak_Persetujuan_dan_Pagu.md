# Isu Arsitek — Kontrak persetujuan dan pagu

- **Untuk**: Arsitek · **Dari**: Tim RKAP
- **Tanggal**: 2026-11-27
- **Acuan**: API-50..55, CALC-08/09, SRS-22..26, RKT-03/04, BR-APR-03, mockup Persetujuan
**Status: Diputuskan (K-28–K-34)**
- **Memblokir**: Tidak; konfirmasi sebelum integrasi produksi.

## Kondisi sekarang

- Mockup perlu memilih versi, tetapi API-50..55 tidak menetapkan daftar versi untuk browser. SRS-22 mencantumkan tiga jalur internal untuk empat tool; tanpa jalur untuk RKT-04.
- PRD menyebut penolakan kembali ke draf, sedangkan SRS-25 membedakan status `dikembalikan` yang bisa diedit dan diajukan ulang.
- WBD menyimpan awal/akhir item, bukan fasing bulanan. Layar Fase 3 memakai bulan mulai. CALC-08 menyebut baris bulanan serta unit PDO pengendali proyek, tanpa aturan baru membagi item multi-bulan.
- Versi independen lintas tahun tidak mempunyai ID asal yang menghubungkan baris; SRS hanya menetapkan kecocokan baris lewat ID asal.

## Usulan

Dokumentasikan GET `/versi` untuk pemilih berizin dan GET `/internal/versi` untuk RKT-04 (hanya versi yang pernah berlaku). Status Dikembalikan tetap bisa diedit. Pagu WBD memakai bulan mulai seperti pohon anggaran; jangan menyebar ke bulan lain tanpa keputusan. Pasangkan baris via ID asal revisi; baris lintas tahun tanpa ID bersama tampil sebagai tambah/hapus. Untuk pemanggil WBD, gunakan ID proyek/versi bila nama proyek tidak unik.

## Keputusan

K-28/K-29: API-32 disahkan; WBD dibagi rata selama jadwal, dan banding lintas tahun memakai identitas bisnis baris.
