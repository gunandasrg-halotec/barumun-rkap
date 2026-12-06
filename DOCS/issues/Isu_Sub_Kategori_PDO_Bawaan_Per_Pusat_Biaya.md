# Isu Arsitek — sub-kategori PDO bawaan tidak dapat berasal dari master bahan saja (X-05)

**Untuk** : Arsitek & Pemilik Produk RKAP · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-06
**Acuan** : SRS RKAP v1.0 `ENT-10`/`ENT-11` (`bahan`, `kegiatan`), `JOB-02` (`SinkronMasterDasar`),
PRD `FR-IMP-05`, `ERR-IMP-14`
**Status** : Menunggu keputusan
**Memblokir** : **Ya** — impor workbook RKAP 2027 ke produksi

## Kondisi sekarang

Impor 10 workbook RKAP 2027 ke produksi (6 Desember 2026) menghasilkan **523 baris**
bertemuan `ERR-IMP-14` "Pilih sub-kategori PDO aktif untuk baris ini" — lebih dari
separuh seluruh baris anggaran. Tanpa penyelesaian, tidak satu pun workbook dapat
disimpan.

`PengolahanImpor::pratinjau` mengambil sub-kategori bawaan dari
`bahan.subkategori_ref_default` atau `kegiatan.subkategori_ref_default`. Keduanya satu
nilai per baris master, padahal sub-kategori PDO yang benar bergantung pada **pusat
biaya baris**, bukan pada bahannya:

| Bahan | Pusat biaya | Sub-kategori PDO yang benar |
| :--- | :--- | :--- |
| Urea | TM | `PBB-PTM` PEMELIHARAAN TM |
| Urea | TBM2/TBM3 | `PBB-PTB` PEMELIHARAAN TBM |
| Urea | BIB | `PBB-BBT` BIBITAN |

Hal yang sama berlaku untuk upah: pekerjaan yang sama di TM masuk `BPL-TMH`, di TBM
masuk `BPL-TBM`, di bibitan masuk `BPL-BBT`. Satu kolom bawaan pada master bahan karena
itu tidak pernah dapat benar untuk semua barisnya.

Tabel `kegiatan` pun masih kosong di produksi, dan mengisinya tidak menyelesaikan
masalah: pencocokannya memakai `kode` dan `nama` yang dinormalkan, sedangkan workbook
menulis ejaan berbeda-beda untuk pekerjaan yang sama ("- Memupuk  Urea Dosis (0.5
Kg/Pk)", "- Memupuk  Urea Dosis ( 0.75  Kg/Pk)"), sehingga tiap ejaan memerlukan satu
baris master tersendiri.

Diverifikasi dengan menjalankan `rkap:impor-data-sumber` di produksi dan membaca
`impor_temuan`, serta membaca `app/Services/PengolahanImpor.php` baris 146–208 dan
`app/Services/SinkronMasterDasar.php`.

## Yang diharapkan dokumen

SRS `ENT-10`/`ENT-11` menempatkan `subkategori_ref_default` sebagai satu kolom pada
masing-masing master, dan `JOB-02` menyegarkannya dari `list_subcategories`. Dokumen
belum menyebut bagaimana bawaan itu dibedakan per pusat biaya.

## Usulan

Sementara ini, perintah `rkap:impor-data-sumber` memuat aturan berurutan dari
`apps/api/database/data/peta_subkategori_pdo.json` dan mengisikan usulannya lewat
`AlurImpor::konfirmasi` — jalur yang sama dengan layar, jadi tercatat di `audit_log` dan
tetap dapat diubah penyusun. Aturannya disusun dari katalog item biaya PDO sendiri
(`list_subcategories` dan `find_expense_items`), bukan dikarang. Seluruh 523 baris
tercakup. Ini jalan keluar sekali pakai, bukan rancangan: aturannya hidup di repositori
kode, sedangkan isinya keputusan akuntansi milik pemilik produk.

Tiga arah yang mohon diputuskan:

1. Sub-kategori bawaan dipindahkan ke pasangan **(pusat biaya × bahan)** dan **(pusat
   biaya × kegiatan)** — misalnya memanfaatkan `kegiatan.pusat_biaya_kode` yang sudah
   ada, ditambah tabel bawaan bahan per pusat biaya.
2. Atau diturunkan dari **`bahan.jenis`** (Pupuk, Herbisida, Material jalan, …) dipadu
   pusat biaya, sehingga bahan baru otomatis terpetakan tanpa penambahan aturan.
3. Di mana aturan itu disimpan agar dapat diubah pemilik produk tanpa rilis kode.

Sampai salah satunya diputuskan, berkas aturan di atas perlu ditinjau pemilik produk
karena isinya menentukan pos biaya PDO setiap baris RKAP.

## Keputusan

<diisi arsitek/pemilik produk>
