# Isu Arsitek — Kolom Total "Bahan : Dolomit" diketik tangan di Excel Binanga & JM

**Untuk** : Arsitek / Pemilik produk · **Dari** : Claude Code (Sprint 2, i2 impor data awal)
**Tanggal** : 2026-12-07
**Acuan** : SRS `CALC-01`, `ERR-IMP-13` · PRD `FR-IMP-04` · Story S2-20
**Status** : Menunggu keputusan
**Memblokir** : Tidak — S2-23 tetap bisa jalan, tetapi empat baris ini akan muncul sebagai peringatan.

## Kondisi sekarang

Sesudah perbaikan operand (`ParserExcel::operandDariTotal`), hitung ulang CALC-01 sama persis dengan
kolom *Total Biaya* Excel pada **11 dari 13** pusat biaya. Yang tersisa hanya empat baris:

| Berkas | Baris | Uraian | Volume | Tarif | Total di Excel | Hitung CALC-01 |
| :--- | ---: | :--- | ---: | ---: | ---: | ---: |
| RKAP TM Binanga 2027 | 61 | Bahan : Dolomit | 3.583,5 Kg | 43.000 | 10.272.700 | 3.081.810 |
| RKAP TM Binanga 2027 | 63 | Bahan : Dolomit | 4.778 Kg | 147.500 | 10.272.700 | 14.095.100 |
| RKAP TM JM 2027 | 59 | Bahan : Dolomit | 3.157,5 Kg | 43.000 | 10.272.700 | 2.715.450 |
| RKAP TM JM 2027 | 61 | Bahan : Dolomit | 4.210 Kg | 147.500 | 10.272.700 | 12.419.500 |

Sel *Total Biaya* keempat baris itu **bukan rumus**, melainkan angka yang diketik: `10272700`. Angka yang
sama muncul pada baris dengan volume dan tarif yang berbeda, bahkan di dua berkas unit yang berbeda —
jadi angka itu tidak dapat diturunkan dari operand baris mana pun. Excel sendiri tidak konsisten di sini,
bukan parser yang salah baca.

Dampak terhadap total unit: TM Binanga −3.368.490 dan TM JM −5.410.450 dibanding kolom Excel.

## Yang diharapkan dokumen

`CALC-01` menetapkan total baris = `volume × dosis ÷ konversi × rotasi × tarif × faktor_alokasi`. Aplikasi
tidak menyimpan angka total yang diketik tangan; selisih terhadap Excel dicatat sebagai peringatan
`ERR-IMP-13` ("Total hasil hitung ulang berbeda dari Excel") untuk diputuskan manusia.

## Usulan

Tidak ada perubahan kode. Keempat baris tetap memunculkan `ERR-IMP-13` di layar Impor Excel, dan unit
Binanga serta JM diminta membetulkan sel Total pada berkas sumbernya (atau menegaskan volume/tarif mana
yang benar) sebelum impor data awal 2027 disimpan.

## Keputusan

<diisi arsitek/pemilik produk>
