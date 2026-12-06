# Isu dokumen — uji penerimaan `list_estates` menggabungkan BN dan JM (X-04)

**Untuk** : Arsitek PT Halotec · cc Tim `barumun-pdo` · **Dari** : Claude Code (repo `barumun-rkap`)
**Tanggal** : 2026-12-05
**Acuan** : SRS Tool MCP PDO v1.0 **§5 Uji penerimaan**, PDO-MCP-01 · SRS Penyempurnaan PDO v1.0 PDO-API-02
**Status** : **Ditutup** 2026-12-06 — diputuskan lewat **K-38**; dokumen sudah disesuaikan
**Memblokir** : Tidak

## Yang tertulis di dokumen

SRS Tool MCP PDO v1.0 §5 butir 1:

> `list_estates` → Binanga = {BN, JM}, Sosa = {SS, SS-RPL}, Kota Pinang = {KP}, Head Office = {HO}.

## Yang benar menurut pemilik produk

Dikonfirmasi 5 Desember 2026:

- **BN dan JM adalah dua kebun yang berbeda.** Keduanya kebetulan dikelola asisten kebun dan kerani
  yang sama, tetapi itu soal penugasan orang — bukan berarti JM bagian dari kebun Binanga.
- **KP ↔ KP-TERNAK dan SS ↔ SS-RPL baru benar-benar berpasangan.** Unit satelit dibuat agar
  pekerjaan tertentu punya anggaran dan realisasi dana operasional tersendiri; `SS-RPL` dibuat untuk
  replanting yang sedang dikerjakan di Sosa.

Data PDO sejalan dengan itu: `plantation_units.linked_unit_id` terisi hanya pada `KP` (→ KP-TERNAK)
dan `SS` (→ SS-RPL); `BN` dan `JM` tidak saling menunjuk.

## Akibat

Uji penerimaan §5 tidak dapat dipenuhi tanpa mengarang pengelompokan yang tidak ada di PDO.
`GET /v1/integration/estates` karena itu diimplementasikan dengan aturan: **kebun = unit yang tidak
ditunjuk unit lain**, `units` = unit itu sendiri + satelitnya. Hasilnya terhadap data produksi:

```
BN = {BN}   JM = {JM}   KP = {KP, KP-TERNAK}   SS = {SS, SS-RPL}   HO = {HO}
```

## Usulan

1. Perbaiki §5 butir 1 SRS Tool MCP PDO menjadi daftar di atas, dan jelaskan bahwa `linked_unit_id`
   menunjuk dari kebun ke unit satelitnya.
2. Tegaskan di SRS bahwa kesamaan pengelola (asisten kebun/kerani) tidak membentuk pengelompokan
   kebun, agar tidak terulang.
3. Bila RKAP memang membutuhkan pengelompokan lain (mis. per wilayah atau per pengelola), itu
   kebutuhan data baru di PDO dan harus diajukan terpisah.

## Keputusan

**K-38 (pemilik produk, 6 Desember 2026) — diterima, dengan dasar yang berbeda.**

Kesimpulan isu ini benar (**BN dan JM adalah dua kebun yang berbeda**), tetapi alasan yang berlaku bukan
"`linked_unit_id` tidak saling menunjuk", melainkan definisi baru:

> **Kebun = lokasi fisik yang memiliki anggaran sendiri.** Kesamaan pengelola/penanggung jawab tidak
> membentuk kebun, dan `linked_unit_id` bukan penentu kebun.

Pengelompokan yang berlaku:

```
Kota Pinang (KP) = {KP, KP-Ternak}   Binanga (BN) = {BN}   Janji Matogu (JM) = {JM}
Sosa (SS) = {SS, SS-RPL}             Head Office (HO) = {HO}
```

`KP-Ternak` adalah unit usaha ternak **di dalam** Kebun Kota Pinang dan beranggaran sendiri (K-36),
`SS-RPL` proyek tanam ulang di lokasi Sosa (K-17) — keduanya unit, bukan kebun. Karena kebun ditentukan
oleh lokasi, pengelompokan ditulis sebagai data (tabel `estates` + `plantation_units.estate_id`, PDO-KBN-01)
dan tidak diturunkan dari `linked_unit_id` (PDO-KBN-02).

Tindak lanjut usulan:

1. **Dikerjakan** — SRS Tool MCP PDO §5 butir 1 dan contoh keluaran PDO-MCP-01 disesuaikan (6 Des 2026).
2. **Dikerjakan** — ditegaskan di PRD §5, SRS Penyempurnaan PDO §3, dan catatan keputusan K-38.
3. **Tidak diperlukan** — RKAP tidak membutuhkan pengelompokan lain; filter pelaporan memakai kebun
   (lokasi) dan unit (FR-LAP-07, K-34).

Akibat yang perlu diketahui tim: harga satuan dan harga TBS kini satu daftar **per kebun**, sehingga
penyeragaman "harga termahal" (BR-HRG-02, K-07) berjalan di dalam BN saja dan di dalam JM saja — tidak lagi
menggabungkan keduanya.
