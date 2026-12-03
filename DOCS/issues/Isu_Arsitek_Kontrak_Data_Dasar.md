# Isu Arsitek — Kontrak data dasar dan blok Panen

**Untuk**: Arsitek dan tim Panen · **Dari**: Tim RKAP
**Tanggal**: 2026-11-27
**Acuan**: PRD FR-DAT-02/03/04/05 · SRS ENT-09..16, API-10..16, SRS-06, Lampiran B
**Status: Diputuskan (K-28–K-34)**
**Memblokir**: Tidak — demo lokal memakai kontrak sementara

## Kondisi sekarang

PRD dan mockup menyebut luas/pokok dibaca dari Panen dan bukan master RKAP. ENT-15 memasukkan snapshot luas/pokok. Mockup menampilkan ancak panen dan saran kenaikan fase, tetapi B-1 tidak menjamin kolom ancak dan tidak ada aturan perubahan fase otomatis. Matriks SRS-06 menyebut satuan sebagai data dasar Admin, sedangkan PRD §4 memberikan pengelolaan data dasar kepada Admin dan FR-DAT-04/05 juga mencakup kegiatan dan bahan. SRS tidak menentukan bentuk muatan API data dasar secara rinci.

## Usulan

Gunakan Panen untuk tampilan blok aktif, dan simpan luas/pokok hanya sebagai snapshot transaksi ENT-15 untuk ketertelusuran, bukan sebagai master. Salin fase eksplisit dari tahun sebelumnya, tanpa mengubah fase otomatis. Jangan mengarang ancak. Admin mengelola master kegiatan, bahan dan satuan sampai matriks diperjelas. Validasi kontrak MCP Panen dan samakan bentuk payload publik sebelum integrasi staging.

## Keputusan

K-31: luas dan pokok adalah snapshot Panen; fase ditetapkan penyusun.
