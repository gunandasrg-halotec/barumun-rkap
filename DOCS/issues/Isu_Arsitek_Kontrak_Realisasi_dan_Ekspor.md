# Isu Arsitek — Kontrak realisasi dan ekspor

- **Untuk**: Arsitek · **Dari**: Tim RKAP
- **Tanggal**: 2026-11-27
- **Acuan**: API-61..65, SRS-30..32/50, MCP-04/08/09/11/13/14, IS-11/12
**Status: Diputuskan (K-28–K-34)**
- **Memblokir**: Integrasi realisasi Panen, PMO, dan Mekari; tidak memblokir laporan anggaran.

## Kondisi sekarang

- Dokumentasi MCP menyebut nama tool Panen/PMO, tetapi kontrak input, baris bulanan, dan keluaran live belum terverifikasi. Mekari belum memiliki pemetaan tag/akun yang disetujui.
- MCP-04 mengirim realisasi per unit, sub-kategori PDO, dan bulan, tanpa pusat biaya RKAP. Satu sub-kategori dapat dipakai beberapa pusat dalam unit yang sama.
- API-65 belum merinci path status dan unduh hasil. SRS-30 belum merinci endpoint membuka ulang periode.
- SRS-30 meminta penutupan otomatis pada tanggal 10, tetapi belum mendefinisikan cara menutup kembali periode yang telah dibuka manual.

## Usulan

Verifikasi skema resmi dan uji kontrak staging; jangan isi angka yang belum tersedia dengan nol. Biaya PDO yang tidak dapat ditentukan secara unik tetap masuk total dan tampil di baris pusat biaya belum terpetakan. Konfirmasi GET status/unduh ekspor (pemilik + tautan bertanda tangan), POST buka ulang periode (Manajer Keuangan + audit), dan aksi menutup ulang periode. Pembukaan manual tidak langsung dibatalkan oleh scheduler.

## Keputusan

K-28/K-32: API-66..69 disahkan; periode yang dibuka manual hanya ditutup kembali oleh Manajer Keuangan.
