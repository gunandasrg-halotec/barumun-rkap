# Isu Arsitek — isian *Ambang peringatan kewajaran* ada di mockup, belum ada di aplikasi

**Untuk** : Arsitek · **Dari** : Claude Code (Sprint 2, increment 3)
**Tanggal** : 2026-12-07
**Acuan** : Mockup `#/kalender` (*Kalender Kerja & Asumsi Data Keuangan*) · `FR-VAL-02` · `ENT-33`
**Status** : Menunggu keputusan
**Memblokir** : Tidak — di luar cakupan story increment 3 (S2-10, S2-15, S2-17, S2-18).

## Kondisi sekarang

Layar *Kalender Kerja & Asumsi Data Keuangan* pada aplikasi memuat kalender kerja, harga TBS per kebun,
keterangan upah HK dari Aplikasi Panen, dan catatan K-43. Tidak ada isian ambang kewajaran.

Nilainya sendiri ada di aplikasi, tetapi di tempat lain: `pengaturan.kewajaran_ambang_persen` (ENT-33,
bawaan `20`), disunting lewat `PUT /api/v1/pengaturan/kewajaran_ambang_persen`, tanpa layar tersendiri.

## Yang diharapkan dokumen

Mockup layar yang sama menampilkan isian terakhir: **"Ambang peringatan kewajaran — ±15% terhadap tahun
lalu / unit sejenis"** (`FR-VAL-02`), dapat disunting Manajer Keuangan.

Dua beda sekaligus: letak isian (belum ada di layar) dan nilai bawaan (mockup ±15%, aplikasi 20%).

## Usulan

Keputusan arsitek: apakah isian ini ditambahkan ke layar Kalender Kerja & Asumsi Data Keuangan sebagai
story tersendiri di sprint berikutnya, dan bawaan mana yang berlaku (15% atau 20%). Bila mockup yang
benar, bawaan `ENT-33` perlu diubah beserta migrasinya.

## Keputusan

<diisi arsitek/pemilik produk>
