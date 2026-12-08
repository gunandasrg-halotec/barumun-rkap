# Isu Arsitek — kolom `satuan kebutuhan` kosong memicu `ERR-IMP-03` palsu

**Untuk** : Arsitek · **Dari** : Claude Code (persiapan S2-23)
**Tanggal** : 2026-12-08
**Acuan** : SRS `ENT-09`..`ENT-11` · `ERR-IMP-03` · `BR-HRG-03` ·
`PengolahanImpor::pratinjau` baris 157–166
**Status** : Terbuka — menunggu keputusan arsitek
**Memblokir** : Tidak — empat baris dapat dilewati dengan membetulkan workbook

## Kondisi sekarang

Diperiksa lewat `impor_temuan` di lingkungan uji (pemulihan basis data produksi, 8 Des) sesudah validasi
seluruh workbook 2027. Empat baris mendapat `ERR-IMP-03` **"Satuan tarif Excel berbeda dari satuan harga
master bahan"** padahal satuan tarifnya tidak pernah ditulis:

| Berkas | Baris | Uraian | `satuan` | `satuan kebutuhan` | Satuan master | Tarif |
| :--- | ---: | :--- | :--- | :--- | :--- | ---: |
| RKAP TBM II BINANGA | r36 | − Round up | `kep` | *(kosong)* | Roundup = LITER | 60.000 |
| RKAP TBM II BINANGA | r37 | − Mantab | `kep` | *(kosong)* | Mantab cair = LITER | 15.000 |
| RKAP TBM III KP | r41 | − Round up | `kep` | *(kosong)* | Roundup = LITER | 60.000 |
| RKAP TBM III KP | r42 | − Mantab/Perekat | `kep` | *(kosong)* | Mantab cair = LITER | 15.000 |

Penyebabnya mundurnya pembacaan di `PengolahanImpor::pratinjau`:

```php
$satuanHarga = $satuan[self::normal($d['satuan_kebutuhan'] ?? $d['satuan'] ?? '')]->kode ?? null;
…
} elseif ($b && $b->satuan_kode !== $satuanHarga) {
    $temu($i, 'ERR-IMP-03', 'Satuan tarif Excel berbeda dari satuan harga master bahan.');
}
```

Bila `satuan kebutuhan` kosong, nilainya diambil dari **satuan basis** — di baris ini `kep` (tangki
gendong), yaitu satuan *pekerjaan menyemprot*, bukan satuan *harga bahan*. Lalu `kep` dibandingkan dengan
LITER dan dilaporkan sebagai beda. Harga Rp60.000/liter Roundup dan Rp15.000/liter Mantab cair yang sudah
tersimpan dari impor KP yang berhasil menunjukkan tarif di keempat baris ini memang per liter.

`ERR-IMP-03` bertingkat **galat**, sehingga `AlurImpor::simpan` menolak batch-nya dan tidak ada tombol di
layar Impor Excel yang dapat menyelesaikannya: `pemetaan_manual` hanya menerima `bahan_id` dan
`subkategori_ref`, tidak satuan.

## Yang diharapkan dokumen

Komentar di kode itu sendiri sudah menyatakan maksudnya:

> "Satuan kebutuhan hanya dipakai untuk mencocokkan harga master bahan; pada baris upah kolom itu kerap
> berisi label seperti 'Premi', dan nilai rupiahnya tidak bergantung padanya."

`BR-HRG-03` menghendaki baris yang **janggal** dikonfirmasi penyusun. Kolom yang tidak diisi bukan
kejanggalan harga; tidak ada pasal PRD/SRS yang menyatakan satuan basis boleh dibaca sebagai satuan harga.

## Usulan

1. **Jangan mundur ke satuan basis (disarankan).** Bila `satuan kebutuhan` kosong, anggap satuan harga =
   satuan master bahan, dan lewati perbandingannya. Baris tetap diperiksa `ERR-IMP-11` (harga janggal),
   jadi harga yang benar-benar menyimpang tetap tertangkap.
2. **Turunkan tingkatnya menjadi peringatan** khusus untuk hal kolom kosong, sehingga penyusun dapat
   mengkonfirmasinya di layar. Lebih longgar, dan menambah satu klik untuk tiap baris semacam ini.
3. **Biarkan seperti sekarang**; unit mengisi kolom `satuan kebutuhan` di workbook. Tidak ada perubahan
   kode, tetapi setiap workbook baru berpotensi mengulang kejadian yang sama.

Usul (1): memperlakukan kolom kosong sebagai "tidak ada informasi", bukan sebagai pernyataan yang
bertentangan. Perlu story tersendiri — **di luar cakupan S2-23**, yang untuk sementara memakai jalan (3).

## Keputusan

_belum diisi_
