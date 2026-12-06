# Isu Arsitek — `areal_statemen` kini satu baris per tahun tanam, bukan per blok (X-08)

**Untuk** : Arsitek & Pemilik Produk RKAP · cc Tim Web · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-06
**Acuan** : SRS RKAP v1.0 `ENT-15`, `API-10`/`API-11`, `SRS-06` · PRD `FR-DAT-03`, §4
**Status** : Menunggu pemutakhiran dokumen (perubahan sudah diminta pemilik produk dan diterapkan)
**Memblokir** : Tidak

## Kondisi sekarang

Dua perubahan diminta pemilik produk pada 6 Desember 2026 dan sudah diterapkan di kode; SRS perlu
menyusul agar dokumen dan kode tidak berbeda.

### 1. Komposisi tahun tanam di dalam satu blok (`ENT-15`)

Umumnya satu blok satu tahun tanam, tetapi ada blok yang memuat beberapa generasi tanaman:
Binanga I A berisi tanaman 1998, 2009, 2023, dan sisipan 2025 sekaligus. Sebelumnya
`areal_statemen` menyimpan satu baris per blok sehingga komposisi itu harus diratakan menjadi satu
fase, dan luas sisipan TBM di dalam blok TM ikut terhitung sebagai TM.

| Sebelum | Sesudah |
| :--- | :--- |
| Kunci `(tahun anggaran, unit, blok)` | Kunci `(tahun anggaran, unit, blok, tahun tanam)` |
| `fase`, `luas_ha`, `pokok` per blok | `tahun_tanam`, `fase`, `luas_ha`, `pokok` per potongan |
| `luas_ha`/`pokok` cuplikan dari Panen | datang dari penyusun; Panen memberi daftar blok dan totalnya |
| `API-11` menerima `blok[] = {blok_ref, fase}` | `blok[] = {blok_ref, komposisi[] = {tahun_tanam, fase, luas_ha, pokok}}` |
| `API-10` mengembalikan `fase` per blok | mengembalikan `komposisi[]` per blok |

Layar Areal & Kalender mendapat tombol **"+ tahun tanam"** untuk memecah blok, dan kolom luas serta
pokok menjadi dapat disunting. Alasannya: hanya penyusun yang tahu pembagian di dalam blok —
`list_blok` Panen menyediakan medan `komposisi_pokok` tetapi isinya masih `null` (lihat X-06).
Bila kelak Panen mengisinya, layar dapat memakainya sebagai nilai awal.

Akibat yang perlu diketahui: luas TM Binanga menjadi **30,89 ha**, bukan 31,31 ha seperti baris
"Total TM" di workbook, karena 0,42 ha sisipan tanam 2025 kini berfase TBM II. Itu memang maksud
perubahannya, tetapi angkanya berbeda dari yang dipakai lembar biaya TM Binanga.

### 2. `MANAJER_KEBUN` menjadi lintas unit (`SRS-06`)

Di PDO peran Manajer Kebun berkedudukan di HO dan mengakses semua unit, sehingga PDO tidak
mengirim `unit_ids` dan cakupannya di RKAP kosong (lihat X-07). Atas keputusan pemilik produk,
peran itu kini masuk `Peran::punyaAksesSemuaUnit()` seperti `MANAJER_KEUANGAN`.

Matriks `SRS-06` perlu diubah dari "unit dalam cakupan" menjadi "semua unit" untuk peran itu.

**Konsekuensi yang perlu disadari:** setelah perubahan ini **tidak ada lagi peran penyusun yang
terikat satu kebun**. Setiap Manajer Kebun dapat membaca dan menyunting areal, RKB, norma, dan
biaya teknis seluruh kebun. Pembatasan cakupan (`SRS-07`) kini hanya berlaku bagi peran pembaca
`ASISTEN_KEBUN` dan `KERANI`. Bila pembatasan per kebun untuk penyusun tetap dikehendaki,
PDO harus memberi pengguna itu daftar unit yang eksplisit dan keputusan ini dibatalkan.

## Usulan

1. Perbarui `ENT-15`, `API-10`, `API-11`, dan matriks `SRS-06` sesuai tabel di atas, serta mockup
   layar Areal & Kalender (baris per tahun tanam, tombol "+ tahun tanam", kolom luas dan pokok
   dapat disunting).
2. Putuskan apakah RKAP perlu memeriksa bahwa jumlah luas dan pokok komposisi sama dengan total
   blok menurut Panen. Sekarang tidak diperiksa, karena angka Panen sendiri belum mutakhir (X-06).

## Keputusan

<diisi arsitek/pemilik produk>
