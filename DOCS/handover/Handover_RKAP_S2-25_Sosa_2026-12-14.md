# Handover S2-25 — Impor data awal RKAP 2027 Kebun Sosa (2026-12-14)

**Status akhir: S2-25 tidak diselesaikan lewat konsol.** Langkah 1–3 dikerjakan. Langkah 4 (simpan) dibatalkan oleh
pemilik produk pada 14 Des 2026 21.40 WIB. Pemilik produk kemudian meminta seluruh data biaya dan produksi RKAP 2027 v0
di produksi dibersihkan. Pengguna (Manajer Keuangan) akan mengimpor sendiri lewat layar Impor Excel mulai 15 Des, supaya
temuan dapat diperbaiki langsung di aplikasi.

## 1. Kode, commit, PR

| Item | Isi |
| :--- | :--- |
| PR | #22 `dokumen/k44-sosa` — di-merge pemilik produk (merge 44c7b7e), dirilis CD 14 Des 14:10 UTC |
| Commit | b0d8049 `SRS-29 S2-25 K-44`: tiga berkas Sosa di `ImporDataSumber::PETA` (unit `SS`; TBM I → `TBM1` unit SS) |
| Uji | `ParserExcelTest` (SRS-29): 14 workbook; 12 baris produksi 2027 Sosa `rencana_excel = true` (1.262.267 kg); total TM 1.064.348.216, PNN 390.558.538, ANG 388.586.495, TBM1 310.531.043; tanpa temuan tingkat berkas; ±1 detik |
| Pemeriksaan | `pint --test` dan `phpunit` (165 tes) hijau lokal (PHP 8.4); CI PR #22 hijau |
| Alias blok | `alias_blok_areal.json` **tidak** diubah: blok Excel 1A–1E (64,51 ha) + 2A (TBM 2026, 30 ha) tidak berpasangan 1:1 dengan blok Panen I A–I F (97,94 ha). Menunggu X-05 |

Catatan total TM: sel Excel K84 = 1.064.348.215,497; angka 1.064.348.216 adalah jumlah total per baris yang dibulatkan
dua desimal (seperti `total_excel` di batch impor). Uji memakai cara yang sama.

## 2. Prasyarat (Langkah 2)

- `list_blok` SS (MCP barumun-panen, 14 Des): 6 blok TM I A–I F, 97,94 ha, tanpa blok TBM → X-05 belum selesai.
- **Keputusan pemilik produk (penyimpangan sementara):** perhitungan memakai 64,51 ha; master Aplikasi Panen diperbaiki
  kemudian. Catatan: importir mengambil luas TM dari `areal_statemen` RKAP, bukan dari Panen; `areal_statemen` SS 2027
  kosong, sehingga target kg/ha terhitung 0 sampai areal SS diisi (layar Areal Statemen atau `rkap:isi-areal` + alias).
- `rkap:sinkron-referensi` exit 0. RKAP 2027 v0 berstatus draf; tahun 2027 dibuka; SS-RPL tidak ada di v0 (K-44).
- Manajer Keuangan satu-satunya: Toto (`toto@…`).

## 3. Backup (server bersama Barumun, `/var/www/rkap.barumun-plantation.com/`)

| Berkas | Ukuran | Waktu (UTC) | Untuk |
| :--- | ---: | :--- | :--- |
| `.rilis/sebelum-44c7b7ef….sql.gz` | 727.938 B | 14:12:45 | cadangan otomatis CD |
| `cadangan-manual/sebelum-impor-sosa-20261214T1423Z.sql.gz` | 728.027 B | 14:23:53 | sebelum uji coba impor Sosa |
| `cadangan-manual/sebelum-pembersihan-2027-20261214T1441Z.sql.gz` | 783.185 B | 14:41 | sebelum pembersihan (kondisi persis sama dengan saat hapus) |

Semua lolos `gunzip -t`. Folder `cadangan-manual/` tidak dirotasi `rilis.sh` (rotasi hanya `.rilis/sebelum-*.sql.gz`, tiga terakhir).

## 4. Uji coba produksi tanpa simpan (Langkah 3)

Perintah (di kontainer `rkap-api`, 14:25:24 UTC, exit 0):

```
php artisan rkap:impor-data-sumber --sebagai=<email Toto> --unit=SS
```

### Rekonsiliasi

| Pusat biaya | Total Excel | Total hitung aplikasi | Selisih | Penyebab |
| :--- | ---: | ---: | ---: | :--- |
| TM | 1.064.348.216 | 1.064.348.207 | −9 | Gaji Mandor Pemeliharaan dibagi 64,51/94,51, faktor dibulatkan 0,682573 |
| PNN | 390.558.538 | 390.558.538 | 0 | — |
| ANG | 388.586.495 | 388.586.495 | −0,01 | Pembulatan premi supir (210,378 trip) |
| TBM1 | 310.531.043 | 310.531.052 | +9 | Bagian mandor 30/94,51 (faktor 0,317427) + pembulatan Round up/Semprot Lalang |
| Produksi 2027 | 1.262.267 kg | 1.262.267 kg | 0 | 12 bulan, sebaran 100%, BJR 18,35; target kg/ha = 0 karena areal SS kosong |

Selisih ±9 di TM dan TBM1 saling meniadakan; total unit +0,06.

### Temuan

| Kode | Tingkat | Baris | Penyelesaian |
| :--- | :--- | :--- | :--- |
| ERR-IMP-03 | galat | TM r19 Bahan: Sertu (Trip ≠ satuan harga master); ANG r20 konsumsi muat sore (Hari panen), r56 Minyak Gemuk (Pail), r67/r68 Doorsmeer (Sebulan) | Belum — perlu satuan/bahan di master data |
| ERR-IMP-10 | peringatan | TM r18 Batu Sungai; TM r46 Nozel kerucut/kuningan; TBM I r69, r77 MOP (KCL) | Belum — bahan ditambah ke master lalu dipetakan Manajer Keuangan di layar |
| ERR-IMP-11, -12 | — | tidak ada | — |
| ERR-IMP-13 | peringatan | TM r9 Mandor −9; TBM I r8 Mandor +9; TBM I r52 −0,01, r54 +0,08; ANG r11 −0,01 | Dikonfirmasi satu per satu di layar (PUTUSAN_MANUSIA) |
| FR-IMP-08 | peringatan | 12 baris rencana produksi | Konfirmasi penggantian di layar |

Pastop, Decis, Metsulindo, NPK 15-15-6-4 sudah cocok ke master. Semua baris mendapat usulan sub-kategori PDO; tidak ada
uraian tak terpeta. Data SS lama yang akan tergantikan: tidak ada (SS kosong).

## 5. Pembersihan data biaya & produksi 2027 v0 (atas permintaan pemilik produk)

Ruang lingkup dipilih pemilik produk: **biaya + produksi; harga satuan, areal, asumsi, audit_log, riwayat impor, dan
master tetap.** Pemilik produk menyetujui juga ikut terhapusnya TBM III KP yang disimpan Toto pukul 14:38 UTC.

Aplikasi tidak punya jalur resmi penghapusan massal. Pelaksanaan: satu transaksi di kontainer `rkap-api`; batch tertahan
dibatalkan lewat `AlurImpor::batalkan` (atas nama Toto); setiap baris yang dihapus dicatat `AuditLog::append(…, 'hapus',
nilai_lama)` atas nama Admin RKAP. Dijalankan sebagai uji dengan rollback lebih dulu, hasil sama. Selesai 14:43:52 UTC.

| Tabel | Sebelum | Sesudah |
| :--- | ---: | ---: |
| baris_rincian | 184 (Rp 963.123.914: TBM2 KP 50, BIB KP 85, TBM3 KP 49) | 0 |
| baris_bulan | 2.208 | 0 (CASCADE) |
| produksi_rencana | 36 (BN, JM, KP) | 0 |
| produksi_histori | 92 (BN, KP 2023–2026, sumber impor_excel) | 0 |
| rkb, komentar | 0 | 0 |
| impor_batch belum disimpan | 18 | 0 (12 disimpan, 50 dibatalkan; riwayat 62/4.889/3.113 utuh) |
| rkap_unit status_siap | — | `belum`, hasil_validasi null (6 unit) |
| audit_log | 565 | 895 (+184 +36 +92 +18) |
| kelompok_kegiatan | 65 | 65 (kosong, tetap) |
| areal_statemen / luas_non_tanaman / harga_satuan / asumsi_tahunan | 27 / 4 / 27 / 4 | sama |
| Master (satuan 30, kegiatan 34, bahan 26, templat_biaya_umum 76, pos_anggaran 17, pengguna_sesi 3, pengaturan 2, tahun_anggaran 1, rkap_versi 1, rkap_unit 6, pusat_biaya 55) | — | sama |

## 6. Rollback

Disarankan lewat database terpisah, lalu salin hanya tabel yang dibutuhkan:

```sh
cd /var/www/rkap.barumun-plantation.com
docker exec rkap-db createdb -U <superuser> rkap_pulih
gunzip -c cadangan-manual/sebelum-pembersihan-2027-20261214T1441Z.sql.gz | docker exec -i rkap-db psql -U <superuser> -d rkap_pulih
# salin baris_rincian, baris_bulan, produksi_rencana, produksi_histori, status impor_batch dan rkap_unit dari rkap_pulih ke rkap
```

Pemulihan penuh: hentikan `rkap-api`, `rkap-api-worker`, `rkap-api-scheduler`, pulihkan dump ke database rkap sesuai
runbook SRS-36 (`infra/backup/README.md`). Ini juga membatalkan semua perubahan lain sesudah 14:41 UTC.

## 7. Validasi unit SS dan SRS-33

Validasi unit SS tidak dijalankan: SS tidak disimpan (Langkah 4 dibatalkan). Syarat SRS-33 yang pasti belum terpenuhi
untuk SS: areal statemen kosong, produksi rencana kosong, pohon anggaran kosong.

## 8. Catatan data terbuka (berkas Sosa, tidak diperbaiki agen)

Dari pemeriksaan 14 Des masih 11 temuan terbuka, antara lain:
- BBM truk jangkos Rp 8.758.400 masih di lembar Angkutan (seharusnya pos Jangkos).
- Histori produksi 2026 (11 bulan realisasi + 1 bulan estimasi 123.000 kg).
- Empat angka yang belum dikonfirmasi Manajer Kebun.
- Data areal: pokok blok 2A 3.874 (lembar Areal, berkas Produksi/TM) vs 3.824 (berkas TBM I).

## 9. Untuk impor oleh pengguna besok

- Semua unit 2027 v0 kosong; impor dari layar **Penyusunan → Impor Excel**. TBM III KP yang disimpan Toto 14 Des ikut
  terhapus dan perlu diimpor ulang.
- SS masih akan tertahan sampai master data dilengkapi: satuan Hari panen, Pail, Sebulan, dan satuan Sertu; bahan Batu
  Sungai, Nozel kerucut, MOP (KCL). Areal SS perlu diisi (64,51 ha TM + 30 ha TBM1) agar target kg/ha tidak 0.
- X-05 (master blok Sosa di Aplikasi Panen) tetap terbuka.
