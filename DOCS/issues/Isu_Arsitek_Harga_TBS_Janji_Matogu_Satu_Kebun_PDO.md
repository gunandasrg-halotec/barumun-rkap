# Isu Arsitek — harga TBS Janji Matogu tidak dapat berbeda dari Binanga

**Untuk** : Arsitek · **Dari** : Claude Code (Sprint 2, increment 3)
**Tanggal** : 2026-12-07
**Acuan** : Mockup `#/kalender` (*Kalender Kerja & Asumsi Data Keuangan*) · K-38 · K-37 · BR-PND-01 ·
`ENT-14`, `API-16`, `CALC-07`
**Status** : Menunggu keputusan
**Memblokir** : Tidak — S2-15 dan S2-10 selesai dengan perilaku yang mengikuti data PDO.

## Kondisi sekarang

Diverifikasi pada aplikasi yang berjalan (web lokal + API lokal, MCP fake) dan pada fixture
`tests/Fixtures/mcp/barumun-pdo/list_estates.json`: tabel harga TBS menampilkan **tiga baris**, karena
`list_estates` PDO menempatkan unit **JM di bawah kebun BN**.

| Kebun | Unit | Harga TBS |
| :--- | :--- | ---: |
| Kota Pinang | KP | 3.000 |
| Binanga | BN, JM | belum diisi |
| Sosa | SS | belum diisi |

Harga TBS disimpan per kebun (`asumsi_tahunan.kebun_ref`/`kebun_kode`, ENT-14, K-37), sehingga **pendapatan
JM selalu memakai harga TBS BN** (CALC-07).

## Yang diharapkan dokumen

Mockup `#/kalender` menampilkan **empat baris**, satu per unit (KP 3.000, BN 2.900, JM 2.900, SS belum
diisi), dengan keterangan: *"kebun = lokasi fisik beranggaran sendiri, sehingga Binanga dan Janji Matogu
boleh berbeda"* (K-38).

## Usulan

Kode tidak dapat mengikuti mockup tanpa keputusan arsitek: daftar kebun beserta unitnya hanya boleh dibaca
dari PDO lewat MCP (K-01, K-20), jadi tidak ada kunci penyimpanan yang membedakan JM dari BN. Tiga pilihan:

1. **Ubah data PDO** — jadikan Janji Matogu kebun tersendiri di `list_estates`. Paling sesuai mockup dan
   K-38; perlu tim `barumun-pdo`, dan memengaruhi aplikasi lain yang memakai daftar kebun PDO.
2. **Pindahkan kunci harga TBS ke unit** — `asumsi_tahunan` memakai `unit_ref` penghasil TBS, bukan
   `kebun_ref`. BN dan JM boleh berbeda tanpa mengubah PDO; perlu revisi ENT-14, API-16, migrasi data, dan
   penyesuaian BR-PND-01/CALC-07.
3. **Terima satu harga untuk BN dan JM** — mockup disesuaikan (baris JM digabung ke Binanga) dan keterangan
   K-38 diperbaiki.

Sampai ada keputusan, aplikasi berjalan dengan pilihan 3 secara de facto.

## Keputusan

<diisi arsitek/pemilik produk>
