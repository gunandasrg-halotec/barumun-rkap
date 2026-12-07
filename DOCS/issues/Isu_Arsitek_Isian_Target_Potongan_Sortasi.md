# Isu Arsitek — Isian *target potongan sortasi* belum ada di mockup maupun aplikasi

**Untuk** : Arsitek PT Halotec · **Dari** : Claude Code (Sprint 2, increment i1)
**Tanggal** : 2026-12-07
**Acuan** : Mockup v0.1 `#/kalender` · PRD v1.0 FR-DAT-09, K-37 · SRS RKAP v1.0 ENT-14
(`target_potongan_sortasi`), API-16 · `handover/Handover_RKAP_Sprint1_2026-12-05.md` §7 butir 3 ·
`planning/Sprint2_Backlog_RKAP.md` S2-16 butir 1
**Status** : Terbuka
**Memblokir** : Tidak — bagian S2-16 yang lain sudah dikerjakan

## Kondisi sekarang

- Layar *Kalender Kerja & Asumsi Data Keuangan* (`PanelKalender`, `apps/web/src/MasterData.tsx`) hanya memuat
  isian **Harga TBS per kebun**, **UMK dasar**, **Kenaikan upah (%)**, dan **Faktor upah mandor**.
  Tidak ada isian **target potongan sortasi** per kebun.
- Mockup `#/kalender` juga tidak menggambarkan isian itu; yang ada hanya rujukan dari layar Anggaran Tahunan
  ("Target per kebun di Asumsi") pada KPI *Potongan sortasi*.

## Yang diharapkan dokumen

- Backlog S2-16 butir 1 menyebut "isian harga TBS, UMK, kenaikan upah, faktor upah mandor, **dan target
  potongan sortasi**" sebagai isian yang harus menampilkan angka tanpa nol di belakang koma.
- Handover Sprint 1 §7 butir 3 meminta pengisian `target_potongan_sortasi` per kebun di layar ini sebagai
  langkah uji staging, dan KPI K-37 pada Anggaran Tahunan memakai nilai itu sebagai anggaran.

## Usulan

1. Arsitek menambahkan isian *Target potongan sortasi (%) per kebun* ke mockup `#/kalender` (hanya untuk kebun
   penghasil TBS, selaras dengan K-41/S2-15), lalu menyesuaikan PRD FR-DAT-09 dan SRS API-16.
2. Claude Code mengerjakan isiannya pada increment yang memuat S2-15/S2-18 (`sprint2/i3-dasbor-asumsi`), memakai
   pemformat `nilaiIsian()` yang sudah dipakai isian asumsi lain (S2-16).

## Keputusan

<diisi arsitek/pemilik produk>
