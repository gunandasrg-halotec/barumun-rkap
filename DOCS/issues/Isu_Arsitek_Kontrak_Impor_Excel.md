# Isu Arsitek — Kontrak impor Excel

**Untuk**: Arsitek · **Dari**: Tim RKAP\
**Tanggal**: 2026-11-27\
**Acuan**: FR-IMP-01/04/06/07, FR-RKP-08, SRS-27..29, API-40..44, ENT-24, mockup Impor Excel\
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Simpan areal/RKB dan sebagian migrasi produksi; tidak memblokir alur biaya.

## Kondisi sekarang

- API-44 hanya mendefinisikan penyimpanan baris biaya. Templat/berkas sumber juga memuat areal, produksi, dan RKB; areal tidak boleh menyalin pokok/luas Excel sebagai data kanonik Panen. Histori produksi eksplisit memiliki tujuan ENT-19; aturan menimpa rencana produksi/areal/RKB lewat impor belum ditetapkan.
- Tampilan mockup menawarkan riwayat dan unggah ulang, sedangkan API tidak menyediakan koleksi batch atau pembatalan, walau ENT-24 mengenal status `dibatalkan`.
- Contoh riwayat mockup memilih nilai Excel untuk dua baris, tetapi FR-IMP-04 dan SRS-29 mengharuskan hitung ulang.

## Yang diharapkan dokumen

Kontrak menentukan tujuan data per jenis, sumber mana yang menang, kapan mengganti data yang ada, dan cara mengakhiri batch bermasalah.

## Usulan

Tetapkan payload dan atomisitas penyimpanan non-biaya. Sementara, jangan simpan areal/RKB atau mengganti rencana produksi tanpa kontrak; histori eksplisit dipisahkan dari estimasi/rencana. Tambahkan endpoint koleksi per versi/unit dan pembatalan batch yang belum disimpan; keputusan sementara ini diperlukan agar kegagalan lama tidak memblokir kesiapan unit. Sajikan angka Excel sebagai pembanding saja.

## Keputusan

K-30: areal hanya pembanding; histori disimpan; rencana produksi dan RKB ditimpa setelah konfirmasi.
