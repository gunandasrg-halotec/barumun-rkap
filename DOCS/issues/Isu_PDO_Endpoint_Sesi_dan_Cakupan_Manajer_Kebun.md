# Isu PDO — endpoint sesi RKAP belum ada dan cakupan Manajer Kebun kosong (X-07)

**Untuk** : Tim `barumun-pdo` · cc Arsitek & Pemilik Produk RKAP · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-06
**Acuan** : SRS RKAP v1.0 `SRS-05`/`SRS-06`, `JOB-03`, `PDO-API-01` · PRD RKAP §4 · K-20
**Status** : Terbuka
**Memblokir** : **Ya** — (a) sesi RKAP mati tiap jam, (b) Manajer Kebun tidak dapat menyusun RKAP unit mana pun

## Kondisi sekarang

RKAP tidak menyimpan peran sendiri: peran dan cakupan unit diambil dari PDO saat masuk, lalu
disimpan sebagai cuplikan di `pengguna_sesi` yang dianggap basi setelah satu jam
(`PenggunaSesi::cakupanBasi()`). Dua hal membuat rantai itu putus di produksi.

### (a) Penyegaran sesi tidak pernah berhasil

`Otentikasi::segarkan()` memanggil `GET /api/v1/integration/users/{id}/access` pada PDO dengan
token layanan `PDO_INTEGRASI_RKAP_TOKEN`. Keduanya belum ada:

| Yang dibutuhkan | Keadaan |
| :--- | :--- |
| `GET /api/v1/integration/users/{id}/access` | **tidak ada** di `routes/api.php` PDO; grup `integration` baru berisi `estates`, `subcategories`, `roles` |
| `GET /api/v1/integration/whoami` | **tidak ada**; RKAP mundur ke `GET /api/v1/auth/me` |
| `PDO_INTEGRASI_RKAP_TOKEN` di `.env` RKAP produksi | **kosong** |

Akibatnya `SegarkanSesi` menghapus token dan menjawab 401 "Peran dan cakupan unit perlu
diperbarui. Silakan masuk kembali." untuk **setiap** pengguna satu jam setelah masuk. JOB-03
praktis tidak berjalan.

### (b) Cakupan unit Manajer Kebun kosong

Jalur mundur `GET /api/v1/auth/me` menyusun `unit_ids` dari `plantation_unit.id` dan
`linked_plantation_unit.id`. Katalog peran PDO sendiri menyebut Manajer Kebun
**"Approval tahap kedua (paralel). Berkedudukan di HO, akses semua unit."** — pengguna HO tidak
terikat satu unit kebun, jadi `plantation_unit` kosong dan RKAP menerima `unit_ids: []`.

SRS RKAP `SRS-06` memberi `MANAJER_KEBUN` hak atas **"unit dalam cakupan"**, dan
`Peran::punyaAksesSemuaUnit()` tidak memasukkan peran itu (berbeda dengan `MANAJER_KEUANGAN`,
`DIREKTUR_*`, `STAFF_*` yang di PDO juga berkedudukan di HO). Dengan cakupan kosong, Manajer
Kebun tidak dapat membaca maupun menyusun unit mana pun — padahal PRD §4 menempatkannya sebagai
**penyusun utama**: areal statemen, produksi, kegiatan, RKB, dan biaya teknis kebun.

Terverifikasi pada 6 Desember 2026: `pengguna_sesi` produksi berisi dua baris, keduanya
`unit_refs = []`; yang bekerja hanya `MANAJER_KEUANGAN` karena peran itu masuk
`punyaAksesSemuaUnit()`.

## Yang diharapkan dokumen

`SRS-05`/`PDO-API-01` menempatkan PDO sebagai satu-satunya sumber identitas, peran, dan cakupan
unit; `JOB-03` menyegarkannya berkala. `SRS-06` menetapkan matriks perannya.

## Usulan

1. **PDO** menyediakan `GET /api/v1/integration/whoami` (untuk token pengguna) dan
   `GET /api/v1/integration/users/{id}/access` (untuk token layanan `INTEGRASI_RKAP`), keduanya
   menjawab `{id, name, email, role_code, unit_ids, is_active}` — bentuk yang sudah dipahami
   `Otentikasi::identitasPdo()`. Untuk peran berkedudukan HO, `unit_ids` berisi **seluruh unit
   aktif**, bukan larik kosong, sehingga cakupan tetap berasal dari PDO dan RKAP tidak perlu
   menebaknya.
2. **RKAP** mengisi `PDO_INTEGRASI_RKAP_TOKEN` di `.env` produksi dengan token akun
   `INTEGRASI_RKAP` setelah endpoint itu ada.
3. **Pemilik produk** memutuskan arti cakupan Manajer Kebun di RKAP. Bila peran itu memang
   lintas unit seperti di PDO, `SRS-06` perlu menyebutkannya dan
   `Peran::punyaAksesSemuaUnit()` ditambah `MANAJER_KEBUN`. Bila Manajer Kebun di RKAP memang
   dibatasi per kebun, PDO perlu memberi pengguna itu daftar unit yang eksplisit. Sampai salah
   satunya dikerjakan, tidak ada orang yang dapat mengisi areal statemen, RKB, atau norma.

## Keputusan

<diisi arsitek/pemilik produk>
