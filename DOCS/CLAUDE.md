# DOCS — Aturan untuk Claude / Agen

Folder ini adalah **sumber kebenaran tunggal** dokumen lintas tim Aplikasi RKAP Barumun. Aturan di
bawah mengikat setiap sesi, dari repositori mana pun sesi itu dibuka.

1. **Baca `CURRENT.md` lebih dulu.** Hanya berkas yang terdaftar di sana yang berlaku. Berkas di
   `archive/` hanya untuk riwayat — jangan dipakai sebagai acuan implementasi.
2. **Urutan PRD → Mockup → SRS.** SRS diturunkan dari PRD dan mockup yang telah disetujui. Setiap
   layar mockup menelusur ke `FR-` di PRD; setiap `API-`/`ENT-` di SRS menelusur ke `FR-`.
3. **Jangan menerbitkan PRD/SRS dari salinan lama.** Versi baru selalu diturunkan dari berkas di
   `product/`/`specs/` saat ini; naikkan nomor versi dari angka di `CURRENT.md`.
4. **Jangan menaikkan nomor versi PRD/SRS/mockup tanpa instruksi pemilik produk (K-16).** Revisi disunting
   di tempat pada versi berlaku dan dicatat di tabel Riwayat dokumen serta `CURRENT.md`.
   **Bila diminta menerbitkan versi baru = satu perubahan utuh:** versi lama → `archive/…`, versi baru →
   `product/` atau `specs/`, perbarui `CURRENT.md` (tabel + Riwayat).
5. **Sesi dari repositori kode tidak menyunting PRD/SRS/`data/`/`design/` langsung.** Temuan
   penyimpangan ditulis sebagai berkas baru di `issues/` memakai `templates/ISSUE.md`.
6. **Jangan membuat folder `docs/` baru di repositori kode** untuk dokumen lintas tim — tulis di sini.
7. Kode ID PRD/SRS (`FR-`, `BR-`, `API-`, `ENT-`, `ERR-`, `SRS-`, …) dipakai apa adanya, tidak
   dinomori ulang.
8. Dokumen ditulis dalam **Bahasa Indonesia**. Data biaya internal tidak pernah masuk ke PRD/SRS.
9. **Integrasi data lewat MCP (K-20).** Data dari PDO, Aplikasi Panen, dan Mekari diambil lewat MCP
   (`barumun-pdo`, `barumun-panen`, `mekari-jurnal`) memakai tool domain bernama; jangan menulis SQL langsung ke
   database aplikasi lain. Tool yang belum ada diusulkan di SRS perubahan aplikasi pemiliknya.
