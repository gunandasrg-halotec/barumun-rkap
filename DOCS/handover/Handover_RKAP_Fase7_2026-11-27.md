# Handover RKAP - Fase 7 (Pengerasan)

**Tanggal:** 2026-11-27. Acuan: PRD/SRS RKAP v1.0 dan mockup v0.1.

## Dikerjakan

- SRS-35: HTTPS wajib di staging/produksi, IP reverse proxy eksplisit, CORS origin web, regresi throttle login 5/menit/IP. Sumber impor tetap privat; unduhan bertanda tangan 24 jam mewajibkan autentikasi dan cakupan unit. Jalur MCP ke API harus lewat listener HTTPS privat.
- NFR-04: pembuatan dan penggantian baris impor mencatat ID rincian, referensi baris sumber, dan nominal di audit append-only.
- SRS-36: [runbook AWS](../../infra/backup/README.md) untuk backup harian 30 hari dan PITR tujuh hari. Drill PostgreSQL 15 lokal lulus; pemulihan WAL memasukkan transaksi sebelum target dan mengecualikan transaksi sesudah target.
- SRS-50: runner kontrak MCP dengan manifest skema, daftar izin tool domain, dan staging opt-in. Cara pakai di [README MCP](../../apps/mcp/README.md).
- [Runbook deploy](../../infra/deploy/README.md): TLS privat/publik, konfigurasi API/worker/MCP, cadangan, dan gerbang staging.

## Bukti SRS-51

| Butir | Bukti lokal | Sisa penerimaan |
| --- | --- | --- |
| 1. Impor | 11 workbook + biaya umum mencapai pratinjau di Fase 4; uji parser, hitung ulang dan koreksi harga tersedia | Migrasi dengan master dan pemetaan PDO riil; tidak semua berkas lolos simpan |
| 2. Konsistensi | Regresi Fase 7 mencocokkan total dasbor, XLSX dan endpoint pagu | Rekonsiliasi data produksi |
| 3. Persetujuan | API menguji tolak, putaran ulang, dua persetujuan, versi berlaku dan pagu. Pengesahan + pagu pernah diuji lokal di Fase 5 | UAT akun dan beban staging |
| 4. Arus kas | API dan web menguji filter, HO hanya biaya, data hilang bukan nol | Realisasi Panen, PMO, dan Mekari belum lengkap |
| 5. MCP mati | Uji fallback PDO via snapshot dan uji tampilan label waktu sumber | Simulasi gangguan layanan eksternal di staging |
| 6. WBD | Fixture 93 item/Rp993.135.930; uji tambah/hapus, draf tidak terbit dan kode item bertahan pada keluaran versi berlaku | Verifikasi PMO live |

## Verifikasi dan sisa rilis

- PHP 8.4/PostgreSQL 15: 78 tes, 1.748 asersi; Pint bersih. MCP: lint dan 3 tes lulus.
- Endpoint MCP, akun baca, dan manifest skema dari pemilik layanan belum tersedia untuk uji staging. Tidak ada klaim seluruh SRS-51 lulus staging.
- Validasi TLS proxy, S3 privat dan restore AWS staging sebelum rilis. Integrasi Panen/PMO dan pemetaan Mekari masih mengikuti [isu realisasi](../issues/Isu_Arsitek_Kontrak_Realisasi_dan_Ekspor.md). Tidak ada operasi AWS produksi dijalankan.
