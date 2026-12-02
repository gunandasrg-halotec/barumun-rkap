# Handover RKAP — Fase 5 (Persetujuan, revisi, pagu dan MCP)

**Tanggal:** 2026-11-27. Acuan: PRD/SRS RKAP v1.0 dan mockup v0.1.

## Selesai

- API-50..53, ENT-27, SRS-25: validasi unit/fasing/harga TBS sebelum ajukan, kunci versi, dua persetujuan direktur tanpa urutan, tolak dengan alasan, reset putaran, riwayat append-only. Pengesahan mengarsipkan versi sebelumnya dan membentuk pagu dalam transaksi yang sama.
- API-54/55, CALC-09: revisi draf menyalin anggaran, fasing, RKB, target produksi dan WBD; versi berlaku tidak berubah sampai revisi disahkan. Banding per baris, kelompok, pusat biaya, sub-kategori.
- CALC-08, ENT-29, SRS-22..24, RKT-01..04: pagu materialisasi (proyek ke unit PDO pengendali), cache Redis per versi dan unit, endpoint layanan privat, MCP baca-saja dengan token klien terpisah. Versi baru langsung memakai namespace cache sendiri.
- SRS-26/JOB-05: outbox notifikasi WhatsApp, worker dan retry tiap lima menit (maks. lima percobaan). Kontrak gateway mengikuti kode PDO (Basic Auth, `X-Device-Id`, `/send/message`), tanpa akses database PDO.
- Web: layar Persetujuan, revisi, perbandingan dan pemilih versi yang dipakai juga di penyusunan dan impor.

## Jalankan & verifikasi

- API: `php artisan migrate`. Isi `RKAP_INTERNAL_TOKEN` yang sama di API/MCP, token klien MCP berbeda. Atur Redis, worker `php artisan queue:work redis --timeout=60`, scheduler `php artisan schedule:work`, dan `RKAP_WA_*` dari gateway serta nomor penerima. Proxy publik tidak boleh meneruskan `/api/v1/internal/*`.
- Web: `npm run dev` di `apps/web`. Untuk demo isi `AUTH_DRIVER=fake` dan jalankan `php artisan rkap:seed-auth`. Gunakan dua akun direktur terpisah. MCP: `npm ci && npm run build && npm start` di `apps/mcp`; lihat README untuk env.
- PHP 8.4/PostgreSQL 15: 68 tes, 1.636 asersi, Pint lulus. Web: 23 tes, lint dan build lulus. MCP: tes HTTP/empat tool dan build lulus.
- Chrome DevTools MCP: Ajukan → Disetujui Sebagian (Direktur Keuangan) → Disahkan (Direktur Operasional); buat R1 dan bandingkan v0/R1. Tolak/pengajuan ulang dan penggantian versi berlaku diuji API.
- Pagu lokal PostgreSQL 15 + Redis 7: 40 panggilan hangat per jalur, satu unit/ satu sub-kategori; p95 API 26,8 ms, MCP 31,3 ms. Pagu dibaca langsung setelah pengesahan; ini bukan uji kapasitas produksi.

## Belum diuji / keputusan

- Gateway WhatsApp nyata dan integrasi PDO/Panen/PMO produksi belum diuji; verifikasi konfigurasi penerima, kredensial, dan proxy sebelum deploy.
- [Isu kontrak](../issues/Isu_Arsitek_Kontrak_Persetujuan_dan_Pagu.md): daftar versi, fasing WBD, serta pasangan baris lintas tahun. Fase 6 (laporan, ekspor, realisasi) belum dimulai.
