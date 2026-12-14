# Isu Arsitek — tarif pekerjaan per kebun ada di Aplikasi Panen, tetapi RKAP belum punya tempatnya

**Untuk** : Arsitek / Pemilik produk · **Dari** : Claude Code (persiapan S2-23)
**Tanggal** : 2026-12-08
**Acuan** : SRS `ENT-09`..`ENT-11` (master bahan, satuan, harga satuan) · `API-12` · `ERR-IMP-12` ·
`K-01`, `K-20` (data lintas aplikasi hanya lewat MCP) · MCP Panen `list_tarif_pekerjaan`
**Status** : Terbuka — menunggu keputusan arsitek
**Memblokir** : Tidak — S2-23 dapat berjalan tanpa ini; impor memakai tarif dari Excel

## Kondisi sekarang

Pemilik produk meminta (8 Des 2026): *"untuk tarif pekerjaan gunakan tarif dari MCP Panen"*. Datanya memang
ada dan memang berbeda antar kebun — diperiksa lewat `mcp__barumun-panen__list_tarif_pekerjaan`:

| Pekerjaan | Satuan | KP | BN |
| :--- | :--- | ---: | ---: |
| Semprot Anak Kayu | kep | 7.500 | **8.000** |
| Semprot Lalang | kep | 7.500 | **8.000** |
| Serak Jangkos TBM | kg | 15 | **20** |
| Truk Langsir Pupuk | — | 65.000 /hk | **25.000 /trip** |
| Kastrasi TBM | — | 216 /pokok | **65.000 /hk** |

**Tetapi RKAP tidak punya tempat menyimpannya.** Diperiksa pada skema produksi:

- `harga_satuan` berkolom `kebun_ref`/`kebun_kode` — per kebun, **tetapi terikat `bahan_id`**, dan master
  `bahan` seluruhnya material (Urea, KCl, Dolomit, Decis, Solar, …). Tidak ada baris upah.
- `kegiatan` tidak punya kolom tarif sama sekali.

Akibatnya baris upah di workbook memakai tarif yang tertulis di Excel apa adanya: baris itu tidak cocok ke
`bahan`, sehingga `ERR-IMP-12` (penyeragaman tarif) tidak pernah menyentuhnya dan tidak ada pembanding.

## Yang diharapkan dokumen

Backlog S2-23 menghendaki data awal "lengkap dan cocok dengan Excel". Tidak ada pasal PRD/SRS yang
menetapkan sumber tarif pekerjaan; `K-20` menetapkan data lintas aplikasi diambil lewat MCP tool domain
bernama, **tanpa menyalin tabel**.

## Usulan

1. **Pemeriksaan saat impor (disarankan).** Saat validasi, bandingkan tarif baris upah terhadap
   `list_tarif_pekerjaan` kebun itu, dan munculkan peringatan — sejalan `ERR-IMP-11`/`ERR-IMP-12` — bila
   berbeda. Tarif tetap milik RKAP, Panen hanya pembanding; tidak ada tabel yang disalin, jadi patuh `K-20`.
   Perlu padanan nama pekerjaan Excel ↔ Panen, yang tidak selalu satu lawan satu.
2. **Master tarif pekerjaan di RKAP**, disegarkan berkala dari Panen seperti referensi lain. Paling nyaman
   dipakai penyusun, tetapi paling dekat dengan "menyalin tabel" yang `K-20` larang.
3. **Biarkan seperti sekarang.** Tarif upah murni dari Excel; perbedaan dengan lapangan tidak terdeteksi
   aplikasi. Paling murah, dan cukup bila kertas kerja Excel memang sudah memakai tarif yang sama.

Usul (1): memenuhi maksud pemilik produk tanpa melanggar `K-20`, dan tidak menambah master yang harus
dirawat dua kali. Perlu story tersendiri — **di luar cakupan S2-23**, yang memang tidak terhalang olehnya.

## Keputusan

_belum diisi_
