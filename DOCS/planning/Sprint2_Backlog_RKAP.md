# Sprint 2 Backlog — Perbaikan Sprint 1, Impor Data Awal & Input Anggaran lewat Form

| | |
| :--- | :--- |
| **Sprint** | 2 — Perbaikan Sprint 1, impor data awal, dan input anggaran lewat form |
| **Status** | **FINAL** — disusun arsitek bersama pemilik produk, 7 Des 2026; siap dikerjakan Claude Code |
| **Periode** | **Senin 7 Desember – Jumat 18 Desember 2026** (10 hari kerja) — dimulai hari ini atas keputusan pemilik produk |
| **Acuan** | Mockup v0.1 (acuan utama, K-40) · PRD v1.0 · SRS RKAP v1.0 · keputusan K-40 s.d. K-44 · `handover/Handover_RKAP_Sprint1_2026-12-05.md` |
| **Kode yang diperiksa** | `main` @ `b3df6e1` (7 Des 2026) |
| **Pelaksana** | Claude Code di repo `barumun-rkap` (coding aplikasi hanya oleh Claude Code, K-40) |
| **Prasyarat** | PR dokumen **#15** (K-40) dan **#16** (K-41–K-43, mockup, backlog ini) di-merge **hari pertama sprint** sebelum Claude Code mulai |

> **Aturan keselarasan (NFR-09, K-40).** Mockup acuan utama. Bila backlog dan dokumen berbeda: **mockup** untuk
> perilaku & tampilan, SRS untuk detail teknis yang tidak tergambar di mockup; catat perbedaannya di `DOCS/issues/`.
> Story bertanda **⚑ Mockup dulu** menunggu arsitek mengubah mockup lalu menyesuaikan PRD & SRS; Claude Code baru
> mengerjakannya setelah dokumen itu di-merge. Story lain sudah memiliki acuan dokumen yang berlaku.

## Latar belakang

1. **Masukan pemilik produk (7 Des 2026):** impor Excel hanya untuk **data awal** supaya tim produksi tidak
   mengetik ulang. Anggaran pendapatan dan biaya **harus tetap bisa diisi dan diubah lewat form**.
2. **Hasil pemeriksaan kode:** form sudah ada (FR-RKP-04: tambah/ubah/hapus baris rincian Level 2; produksi;
   gaji & biaya umum; nominal bulanan PDL/PTR/HBB; WBD). Namun dalam praktik pengguna merasa hanya bisa lewat
   Excel, karena:
   - tombol form hanya muncul untuk **Manajer Keuangan / Manajer Kebun** pada versi **Draf/Dikembalikan**, tanpa
     pesan apa pun bagi peran lain, sedangkan menu *Impor Excel* selalu terlihat;
   - tombol **＋ Rincian** tersembunyi sampai pusat biaya dibuka (▸);
   - **kelompok kegiatan tidak bisa ditambah lewat form.** Saat tahun dibuka, tiap pusat biaya hanya punya satu
     kelompok generik (mis. "Pemeliharaan TM"). Struktur rinci (Pemupukan, Jalan & parit, Pengendalian gulma, …)
     hanya terbentuk lewat impor. Akibatnya, biaya yang diketik di form tidak bisa dipecah ke pos A3/A4/A5.
3. **Temuan dari dasbor RKAP 2027 v0** (tangkapan layar 7 Des 2026).
4. **Temuan layar Kalender & Asumsi** (tangkapan layar `rkap.barumun-plantation.com/#/kalender`, 7 Des 2026,
   peran Manajer Keuangan) dan keputusan pemilik produk tentang unit penghasil TBS.

## Ringkasan (urut prioritas)

| ID | Story | Epic | Poin | Prioritas | Catatan |
| :--- | :--- | :--- | :---: | :---: | :--- |
| S2-14 | **Judul baris tabel tidak terbaca** — pohon anggaran, Kalender (Bulan), Harga TBS (Kebun) | E | 3 | **Wajib · P1** | Bug — regresi S1-12, seluruh aplikasi |
| S2-20 | Selisih nilai impor vs Excel (TBM II KP 217,3 jt vs 117,1 jt; Bibitan KP 50,5 jt vs 130,9 jt) + impor tertahan | E | 5 | **Wajib · P1** | Bug — investigasi `rkap:impor-data-sumber` |
| S2-11 | Isi `pos_anggaran_default` kegiatan Pemeliharaan TM | G | 2 | **Wajib · P1** | SRS-09a — prasyarat S2-23 |
| S2-23 | **Impor ulang data awal RKAP 2027** semua unit + rekonsiliasi Excel | F | 5 | **Wajib · P1** | Bergantung S2-20, S2-11, S2-24 |
| S2-25 | **Impor data awal Sosa** (Produksi, TM, TBM I) + rekonsiliasi | F | 3 | Wajib · P1 | K-44 — bergantung X-05, X-06 |
| S2-24 | Gaji & Biaya Umum untuk **KP-Ternak** (pusat biaya `GSK`/`BUM`, pos T) | F | 3 | Wajib | K-41 — mockup, PRD, SRS siap |
| S2-01 | Kolom *Kelengkapan* di dasbor selalu "—" | E | 2 | Wajib | Bug — FR-RKP-01 |
| S2-02 | Pendapatan, laba & COP tampil Rp 0 padahal harga TBS belum ditetapkan | E | 3 | Wajib | Bug — FR-RKP-01, BR-PND-01 |
| S2-03 | Format angka produksi di kartu dasbor tidak seragam | E | 1 | Wajib | Bug |
| S2-16 | Format angka isian asumsi (`3020,000000`) | E | 1 | Wajib | Bug |
| S2-15 | Harga TBS hanya untuk unit penghasil TBS (tanpa HO, KP-Ternak, SS-RPL) | H | 2 | Wajib | K-41 — mockup, PRD, SRS siap |
| S2-17 | Ganti nama menu → *Kalender Kerja & Asumsi Data Keuangan* | H | 1 | Wajib | K-41 — mockup, PRD, SRS siap |
| S2-07 | Form input mudah ditemukan + pesan peran | F | 3 | Wajib | FR-RKP-04, NFR-11 |
| S2-09 | Pendapatan lewat form dalam satu layar | F | 3 | Wajib | FR-RKP-09, FR-RKP-15 |
| S2-10 | Harga TBS: jalan pintas & jejak penetapan | F | 2 | Wajib | FR-DAT-09, BR-PND-01 |
| S2-21 | Status impor per berkas/pusat biaya per unit | F | 3 | Wajib | FR-IMP-01..03, FR-RKP-01 |
| S2-06 | Tambah/hapus **kelompok kegiatan** lewat form, **dipilih dari master** | F | 5 | Wajib | K-42 — mockup, PRD, SRS siap |
| S2-18 | **Hapus** isian UMK, faktor upah mandor, kenaikan upah (dihitung di kertas kerja) | H | 2 | Wajib | K-43 — mockup, PRD, SRS siap |
| S2-05 | Perbaikan temuan uji staging/UAT Sprint 1 | E | 5 | Wajib | Cadangan kapasitas |
| S2-19 | Aturan K-40 (mockup acuan utama) di dokumen repo | — | 0 | Wajib | Dokumen saja — PR #15 (arsitek) |
| S2-04 | Keterangan kartu OPEX dan COP kebun | E | 1 | Sebaiknya | Periksa terhadap mockup |
| S2-08 | Salin/duplikat baris rincian | F | 3 | Sebaiknya | ⚑ Mockup dulu |
| S2-22 | Label pos OPEX/CAPEX di pohon anggaran | F | 1 | Sebaiknya | ⚑ Mockup dulu |
| S2-12 | Baris BIAYA arus kas: per pos atau per pusat | G | 3 | Bergantung | Menunggu keputusan isu |
| S2-13 | Impor templat HO, pendapatan lain-lain, ternak | G | 5 | Bergantung | IS-08, K-12 — format HO belum ada |
| X-01 | **Eksternal** — PDO `ditransfer` | — | — | Prasyarat live | tim `barumun-pdo` / `mcp-pdo` |
| X-02 | **Eksternal** — Panen PNN-T-04 (potongan sortasi) | — | — | Prasyarat live | tim Panen / `mcp-panen` |
| X-03 | **Eksternal** — Panen: harga transaksi PKS/RAM 2026 kosong (Rp 0) di beberapa bulan | — | — | Data | tim Aplikasi Panen |
| X-05 | **Eksternal** — master blok Sosa di Aplikasi Panen diperbarui setelah tanam ulang (TM 64,51 ha + blok TBM 2026) | — | — | Prasyarat S2-25 | tim Aplikasi Panen |
| X-06 | **Eksternal** — berkas RKAP Sosa revisi sesuai hasil pemeriksaan 14 Des | — | — | Prasyarat S2-25 | **Diterima 14 Des** (`DOCS/data/`); 11 temuan non-penghambat masih terbuka |
| X-04 | **Eksternal** — templat Gaji & Biaya Umum yang sudah diisi dari KP, KP-Ternak, BN, JM, SS | — | — | Data | unit kebun — **minggu depan (14–18 Des)** |
| | **Total Wajib** | | **54** | | + 13 poin Sebaiknya/Bergantung |

P1 = dikerjakan lebih dulu; tanpa P1, data awal RKAP 2027 tidak dapat dipakai menyusun anggaran.

Epic: **E** Perbaikan Sprint 1 · **F** Input anggaran lewat form · **G** Sisa keterbatasan Sprint 1 ·
**H** Asumsi tahunan (Kalender Kerja & Asumsi Data Keuangan).

---

## Epic E — Perbaikan Sprint 1

### S2-01 · Kolom *Kelengkapan* selalu "—" — 2 poin
**Gejala:** tabel *Status penyusunan per unit* di Dasbor menampilkan "—" untuk semua unit.
**Penyebab:** `Laporan.tsx` membaca `unit.kelengkapan`, tetapi API dasbor (`LaporanRkap::dasbor`, API-60) tidak
pernah mengirim field itu.
Acuan: PRD FR-RKP-01 ("status (dengan kelengkapan isi)") · SRS API-60, SRS-33.

Kriteria penerimaan:
1. API-60 mengirim `kelengkapan` (0–100) per unit, dihitung dari syarat siap SRS-33 yang sudah terpenuhi.
2. Dasbor dan Draft RKAP menampilkan bilah kemajuan; unit *Siap* = 100 %.
3. Uji fitur API + Vitest untuk unit kosong, sebagian, dan siap.

### S2-02 · Pendapatan, laba & COP tampil Rp 0 bila harga TBS belum ditetapkan — 3 poin
**Gejala:** kartu Pendapatan "Rp 0" dengan catatan "harga belum ditetapkan"; Laba (EBITDA) juga "Rp 0".
Angka nol terbaca sebagai hasil hitung.
Acuan: PRD FR-RKP-01 ("bila harga kebun belum ditetapkan, pendapatan ditandai **belum dihitung**"), BR-PND-01,
BR-HIT-07.

Kriteria penerimaan:
1. Pendapatan unit/kebun tanpa harga TBS = `null` (bukan 0) di API-60/70 dan layar Draft RKAP.
2. Kartu Pendapatan & Laba menampilkan "Belum dihitung" bila ada kebun dalam cakupan tanpa harga, dengan daftar
   kebun yang belum ditetapkan.
3. COP kebun "—" bila kg TBS atau biaya A1–A6 belum ada (bukan Rp 0/kg).
4. Uji: satu kebun berharga + satu belum → total ditandai sebagian.

### S2-03 · Format angka produksi tidak seragam — 1 poin
**Gejala:** "BN 638,95 ton · JM 231,728 ton · KP 3.527 ton" (desimal berbeda-beda).
Kriteria penerimaan: semua ton di kartu dan tabel memakai satu aturan desimal (usul: 1 desimal di kartu,
0 desimal untuk ≥ 1.000 ton mengikuti mockup) lewat satu fungsi `format.ts`; uji Vitest.

### S2-04 · Keterangan kartu OPEX dan COP kebun — 1 poin
**Gejala:** subjudul kartu OPEX hanya "KP"; tidak menjelaskan komponen.
Kriteria penerimaan: subjudul mengikuti mockup `#/dasbor` (komponen A1–A6 + T + B dan unit penyumbang).
Bila mockup berbeda dengan PRD, catat sebagai isu.

### S2-05 · Perbaikan temuan uji staging/UAT Sprint 1 — 5 poin
Cadangan kapasitas untuk temuan dari langkah uji staging di handover Sprint 1 §7 (layar vs mockup, lebar
1366/1920 px, kontrak MCP). Setiap temuan dicatat sebagai butir di bawah story ini sebelum dikerjakan.

### S2-14 · Judul baris tabel tidak terbaca — 3 poin · prioritas 1
**Gejala (tangkapan layar 7 Des 2026):**
- **Pohon anggaran** (*Anggaran per Unit/Kebun* → KP): nama pusat biaya (Pemeliharaan TM, TBM I–III, Bibitan,
  Panen, Angkutan TBS, Traksi, Gaji staf, Biaya umum, Pendapatan lain-lain) beserta tombol ▸ hampir tak terlihat —
  teks putih di atas latar mint. Layar utama penyusunan anggaran praktis tidak bisa dipakai.
- **Kalender & Asumsi:** kolom **Bulan** (Kalender kerja) dan **Kebun** (Harga TBS) tampil kosong — teks putih di
  atas latar putih.
**Penyebab:** gaya tabel seragam S1-12 (`style.css`, `.app table th { color: #fff }`) juga berlaku untuk
`<th scope="row">` di badan tabel, sedangkan latar baris badan dibuat putih/selang-seling.
**Dampak:** semua tabel yang memakai judul baris di badan tabel, bukan hanya layar ini.
Kriteria penerimaan:
1. `tbody th` memakai warna teks dan garis sel data (mockup `table td`); header `thead th` tetap hijau-putih.
2. Baris grup pohon anggaran (`.grup-anggaran`, latar mint): nama pusat biaya, tombol ▸/▾, nama kelompok, dan
   tombol **＋ Rincian** terbaca dengan kontras cukup (WCAG AA ≥ 4,5:1), mengikuti mockup `#/unit`.
3. Periksa semua layar dengan tabel (Pohon anggaran, Kalender, Harga Satuan, Areal, Draft RKAP, Anggaran Tahunan,
   Arus Kas, Serapan, Impor, Presentasi) — baris grup/total tetap sesuai gaya masing-masing.
4. Uji visual manual 1366/1920 px dengan tangkapan layar di PR + satu uji Vitest yang memastikan judul baris tidak memakai kelas header.

### S2-16 · Format angka isian asumsi — 1 poin
**Gejala:** isian harga TBS tampil `3020,000000`: API mengirim desimal 6 angka (`3020.000000`, ENT-14) dan
nilainya langsung dipakai sebagai isi kotak isian.
Kriteria penerimaan:
1. Isian harga TBS, UMK, kenaikan upah, faktor upah mandor, dan target potongan sortasi menampilkan angka tanpa nol
   di belakang koma (`3020`; `2,5` tetap `2,5`).
2. Di sebelah isian Rupiah tampil nilai terformat (`Rp 3.020/kg`) agar mudah dibaca.
3. Periksa isian angka lain yang membaca desimal ENT (harga satuan, norma, areal) dengan aturan yang sama.
4. Vitest: `3148.000000` → `3148`.

### S2-20 · Selisih nilai impor vs Excel dan impor tertahan — 5 poin · prioritas 1
**Temuan (7 Des 2026, pohon anggaran KP v0):** hanya TBM II dan Bibitan yang terisi, dan **nilainya tidak sama
dengan Excel**. Simulasi parser aplikasi (`ParserExcel`, jenis `excel_kebun_2027`) pada berkas di `DOCS/data/`:

| Berkas KP | Lembar → pusat biaya | Baris terbaca | Total Excel | Di aplikasi |
| :--- | :--- | ---: | ---: | ---: |
| RKAP TM KP (2) | Pemel TM → TM | 55 | Rp 2.203.101.670 | Rp 0 |
| | RKAP Panen → PNN | 16 | Rp 710.902.635 | Rp 0 |
| | RKAP Angkutan → ANG | 39 | Rp 611.405.920 | Rp 0 |
| RKAP TBM II KP (3) | Pemel TBM II → TBM2 | 50 | Rp 117.058.272 | **Rp 217.333.715** |
| RKAP TBM III KP (1) | Pemel TBM III → TBM3 | 52 | Rp 702.344.717 | Rp 0 |
| RKAP Bibitan KP (2) | RKAP BIBITAN → BIB | 85 | Rp 130.890.803 | **Rp 50.457.803** |

Parser membaca semua lembar tanpa temuan tingkat berkas, jadi kosongnya TM, Panen, Angkutan, dan TBM III bukan
karena berkas gagal dibaca.

**Konteks (pemilik produk, 7 Des 2026):** data diimpor oleh Claude Code lewat perintah
`php artisan rkap:impor-data-sumber` (`ImporDataSumber.php`), bukan lewat layar. Perintah ini memakai
`AlurImpor` yang sama dengan layar, sehingga:
- berkas yang masih punya temuan **galat**, peringatan yang belum dikonfirmasi, atau **ERR-IMP-10** (bahan tidak
  cocok, wajib dipetakan manusia) **tertahan** dan tidak disimpan. Ini penjelasan paling mungkin untuk TM, Panen,
  Angkutan, dan TBM III KP yang kosong;
- opsi `--konfirmasi` mengonfirmasi **semua peringatan** atas nama pengguna `--sebagai` tanpa ditinjau orang.
  Bila dipakai, peringatan selisih tarif/harga bisa lolos tanpa diperiksa, dan ini bisa menjelaskan selisih
  nilai TBM II dan Bibitan.

Kriteria penerimaan:
1. Investigasi riwayat batch impor KP (API-27/28) **dan keluaran perintah `rkap:impor-data-sumber`** (opsi yang
   dipakai, berkas berstatus *tertahan*, peringatan yang dikonfirmasi otomatis). Hasilnya ditulis di handover.
2. Rekonsiliasi per baris TBM II dan Bibitan: Excel vs CALC, dengan penyebab tiap selisih (tarif diganti harga
   master K-07, dosis/konversi, baris induk/bahan ganda, baris hilang).
3. Bila penyebabnya cacat kode, perbaiki dan tambahkan uji acuan memakai berkas KP (lihat
   `issues/Isu_Arsitek_Uji_Acuan_Rumus_Excel.md`). Bila penyebabnya perbedaan harga master yang disengaja,
   tampilkan di pratinjau.
4. Perintah `rkap:impor-data-sumber` mencetak **Total Excel vs Total hitung per pusat biaya** di akhir setiap
   berkas, dan opsi `--konfirmasi` tidak lagi mengonfirmasi peringatan selisih nilai/tarif tanpa peninjauan
   (keputusan pemetaan & selisih tetap milik manusia, sesuai catatan di kelas perintah itu).
5. **Pratinjau impor di layar menampilkan Total Excel vs Total hitung aplikasi per pusat biaya**, beserta selisih
   dan jumlah baris tak terpetakan, sebelum tombol Simpan.

---

## Epic H — Asumsi tahunan (Kalender Kerja & Asumsi Data Keuangan)

### S2-15 · Harga TBS hanya untuk unit penghasil TBS — 2 poin
**Keputusan pemilik produk (7 Des 2026):**
- **KP-Ternak** = unit usaha ternak sapi di Kebun KP → tidak memerlukan harga TBS.
- **HO** tidak memproduksi TBS → tidak tampil di tabel harga TBS.
- **SS-RPL** = unit PDO proyek replanting, tidak menghasilkan TBS.

**Gejala saat ini:** tabel *Harga TBS 2027* menampilkan baris **Head Office** dengan isian harga, dan kolom Unit
memuat `KP, KP-TERNAK` serta `SS, SS-RPL`. API juga menerima harga TBS untuk kebun HO.
Acuan: BR-PND-01, BR-HO-01, BR-TRK-01, K-17, K-18, K-36, K-38 · ENT-14 · API-16.
Kriteria penerimaan:
1. Satu aturan "unit penghasil TBS" dipakai bersama API dan web: bukan HO, bukan unit ternak (`*-TERNAK`), bukan
   proyek tanam ulang (`*-RPL`/jenis `proyek`).
2. Tabel harga TBS hanya menampilkan kebun yang punya unit penghasil TBS; kolom Unit hanya unit itu
   (KP, BN, JM, SS). Keterangan singkat: "HO, unit ternak, dan proyek tanam ulang tidak memerlukan harga TBS."
3. API-16 menolak `harga_tbs` dan `target_potongan_sortasi` untuk kebun tanpa unit penghasil TBS (422,
   `kebun_kode`).
4. Data harga TBS HO yang telanjur tersimpan (bila ada) diabaikan oleh perhitungan & laporan.
5. Uji API (HO ditolak) + Vitest (HO, KP-TERNAK, SS-RPL tidak tampil).
Dokumen **sudah** diselaraskan (K-41): mockup `#/kalender`, PRD BR-PND-01/FR-DAT-09, SRS API-16 (422 `kebun_kode`).

### S2-17 · Ganti nama menu → *Kalender Kerja & Asumsi Data Keuangan* — 1 poin
Keputusan pemilik produk (K-41).
Kriteria penerimaan:
1. Dokumen **sudah** diselaraskan (K-41): mockup menu & judul layar, PRD NFR-11/FR-DAT-09, SRS-04.
2. Ganti di menu (`App.tsx`), judul halaman, Peta Layar, dan semua teks rujukan (Produksi & Pendapatan,
   Anggaran Tahunan KPI sortasi).
3. Ejaan baku: **Kalender** (bukan "Kalendar").

### S2-18 · Hapus isian UMK, faktor upah mandor, kenaikan upah — 2 poin
**Keputusan pemilik produk (K-43, 7 Des 2026):** ketiga angka ini dipakai di **kertas kerja (Excel)**; yang masuk ke
RKAP adalah **angka hasil perhitungan** (mis. tarif gaji mandor per bulan sebagai tarif baris). RKAP tidak melakukan
perhitungan ini.
Acuan: K-43 · mockup `#/kalender` (isian dihapus, catatan K-43), `#/harga` (baris "UMK × 110% (mandor)" dihapus) ·
PRD FR-DAT-06/09, BR-HRG-01 · SRS ENT-14, API-16, API-70.
Kriteria penerimaan:
1. Isian **UMK dasar**, **Kenaikan upah (%)**, dan **Faktor upah mandor** dihapus dari layar *Kalender Kerja & Asumsi
   Data Keuangan*; tampil catatan bahwa angka tersebut dihitung di kertas kerja, mengikuti mockup.
2. API-16 menolak kunci `umk`, `faktor_upah_mandor`, `kenaikan_upah` (422 `kunci`); blok `asumsi` API-70 tidak lagi
   memuat `umk`.
3. Data asumsi dengan ketiga kunci itu yang telanjur tersimpan dibersihkan lewat migrasi (dapat di-rollback) atau
   diabaikan, dan tercatat di handover.
4. Uji API (kunci ditolak, API-70 tanpa `umk`) + Vitest (isian tidak tampil).

--- | :--- | :--- | :--- |
| **UMK** (per kebun) | Dasar upah bulanan mandor/karyawan bulanan | tarif bulanan = UMK × faktor | Pemel TM: UMK Rp 2.386.000 |
| **Faktor upah mandor** | Tarif bulanan mandor | tarif mandor/bulan = UMK × faktor (110%); baris gaji mandor = tarif × 12 × faktor alokasi (luas fase ÷ luas total) | 2.386.000 × 110% × 162,87/200 = Rp 2.137.343/bln → **Rp 25.648.116/th** (sama dengan Excel baris 8) |
| **Kenaikan upah %** | Tarif HK Aplikasi Panen untuk tahun anggaran | tarif anggaran = tarif Panen × (1 + kenaikan %), **hanya bila** Panen belum punya tarif yang berlaku di tahun anggaran (agar tidak naik dua kali) | HK Rp 65.000 × 1,05 = Rp 68.250 |

Catatan data: di Excel KP, Pemel TM memakai UMK **Rp 2.386.000**, sedangkan Panen memakai **Rp 2.586.000**
("naik 110% dari 2586000"). Angka UMK 2027 per kebun perlu ditetapkan satu. UMK berlaku per kabupaten, jadi
usulannya UMK disimpan **per kebun** seperti harga TBS.
Pilihan B: ketiga isian dihapus dari layar, dan tarif mandor diketik langsung sebagai tarif baris.

Kriteria penerimaan: setelah keputusan, arsitek mengubah mockup → PRD/SRS (rumus CALC baru, `sumber_angka` baris
upah menunjuk asumsi); Claude Code mengimplementasikan dengan uji angka contoh di atas. Tidak boleh ada isian asumsi
yang tampak berpengaruh tetapi tidak dipakai.

---

## Epic F — Input anggaran lewat form

**Prinsip (masukan pemilik produk):** Impor Excel = pengisian **data awal**. Semua angka anggaran — produksi,
pendapatan, dan biaya — dapat **ditambah, diubah, dan dihapus lewat form** tanpa Excel, termasuk setelah impor.

### S2-06 · Tambah/hapus kelompok kegiatan lewat form, dipilih dari master — 5 poin
**Masalah:** tidak ada endpoint maupun tombol untuk membuat kelompok kegiatan di pusat biaya. Unit yang diisi
lewat form hanya punya satu kelompok generik per pusat biaya, sehingga pemetaan pos (A3 pupuk & jangkos / A4 /
A5 jalan & parit) tidak bisa dilakukan.
Acuan: **K-42** · mockup `#/unit` (tombol ＋ Kelompok, drawer *Tambah kelompok kegiatan*) · PRD FR-RKP-04, BR-STR-01 · SRS ENT-06 (`kegiatan_id`), SRS-09a, **API-72**, API-71, **ERR-RKP-05**.

Kriteria penerimaan:
1. Dokumen **sudah** diselaraskan (K-42): kelompok dipilih dari **master kegiatan** pusat biaya itu; **tidak ada nama bebas**.
2. Tombol **＋ Kelompok** di baris pusat biaya ber-rincian (bukan GSK/BUM, INV/WBD, atau pusat biaya nominal
   bulanan) membuka daftar kegiatan master yang belum dipakai; pos anggaran = `kegiatan.pos_anggaran_default`
   (dapat diubah ADMIN lewat API-71). Kelompok baru tampil kosong dengan **＋ Tambah rincian** dan **Hapus kelompok**.
3. Kegiatan yang sama tidak dapat dipakai dua kali di satu pusat biaya; kelompok yang masih berisi baris tidak dapat dihapus (ERR-RKP-05).
4. Hanya penyusun pada versi Draf/Dikembalikan; semua perubahan diaudit (`AuditLog::append`).
5. Uji: buat kelompok → tambah baris → total pos A3/A4/A5 berubah sesuai; peran tanpa hak → 403.

### S2-07 · Form input mudah ditemukan + pesan peran — 3 poin
Acuan: PRD FR-RKP-04, NFR-11 · Mockup `#/unit`.

Kriteria penerimaan:
1. Di *Anggaran per Unit/Kebun*, setiap kelompok kosong menampilkan keadaan kosong: "Belum ada rincian —
   **＋ Tambah rincian** atau Impor Excel untuk data awal".
2. Tombol **＋ Rincian** terlihat tanpa harus membuka pusat biaya satu per satu (mis. tombol *Buka semua* aktif
   bawaan untuk unit yang masih kosong, atau tombol tambah di baris pusat biaya).
3. Bila pengguna tidak berhak menyunting, tampilkan alasannya: peran ("Anda masuk sebagai Direktur — penyusunan
   dilakukan Manajer Keuangan/Manajer Kebun") atau status versi ("Versi sudah diajukan").
4. Layar *Impor Excel* diberi keterangan: "Impor dipakai untuk data awal; perubahan selanjutnya lewat form".
5. Vitest untuk keadaan kosong dan ketiga pesan hak akses.

### S2-08 · Salin/duplikat baris rincian — 3 poin · ⚑ Mockup dulu
Mempercepat input tanpa Excel: tombol **Duplikat** pada drawer rincian (salin semua isian ke baris baru) dan
**Salin kelompok dari unit lain** dalam versi yang sama (mis. Pemupukan BN → JM, harga satuan mengikuti kebun
tujuan, BR-HRG-01).
Kriteria penerimaan: baris salinan bertanda `sumber = layar`, diaudit, dan dihitung ulang dengan harga kebun
tujuan; uji untuk BN → JM dengan harga berbeda (K-38).

### S2-09 · Pendapatan lewat form dalam satu layar — 3 poin
Saat ini pendapatan TBS dihitung dari form *Produksi & Pendapatan* (target kg/ha, BJR, sebaran), sedangkan
pendapatan lain-lain (PDL) diisi di grid nominal bulanan di pohon anggaran — terpisah dan sulit ditemukan.
Acuan: PRD FR-RKP-09, FR-RKP-15 (a), BR-PND-01.

Kriteria penerimaan:
1. Layar *Produksi & Pendapatan* menampilkan ringkasan pendapatan unit: P1 penjualan TBS (kg × harga) +
   P2 pendapatan lain-lain, dengan tombol **Isi pendapatan lain-lain** yang membuka grid PDL yang sama.
2. Unit Ternak: pendapatan ternak (P3) dapat diisi lewat form yang sama.
3. HO tidak tampil (BR-HO-01).
4. Vitest: total pendapatan = P1 + P2 sesuai API-70.

### S2-10 · Harga TBS: jalan pintas & jejak penetapan — 2 poin
Acuan: FR-DAT-09, BR-PND-01, K-18, K-38.

Kriteria penerimaan:
1. Kartu Pendapatan (Dasbor) dan layar *Produksi & Pendapatan* menautkan ke *Kalender & Asumsi* bila ada kebun
   tanpa harga; untuk Manajer Keuangan tautan langsung ke isian harga kebun itu.
2. Tabel harga TBS menampilkan siapa dan kapan menetapkan (dari audit).
3. Peran selain Manajer Keuangan melihat keterangan "Ditetapkan Manajer Keuangan".

### S2-23 · Impor ulang data awal RKAP 2027 semua unit — 5 poin · prioritas 1
**Tujuan:** RKAP 2027 v0 berisi data awal yang **lengkap dan cocok dengan Excel** untuk semua unit yang berkasnya
tersedia, sebagai titik awal penyusunan. Perubahan selanjutnya lewat form.
Bergantung pada: **S2-20** (penyebab selisih ditemukan dan diperbaiki), **S2-11** (pos default Pemeliharaan TM),
**S2-24** (Gaji & Biaya Umum KP-Ternak), dan **X-04** (templat Gaji & Biaya Umum yang sudah diisi).

Cakupan berkas (`ImporDataSumber::PETA`, `DOCS/data`):

| Unit | Berkas |
| :--- | :--- |
| KP | Produksi KP (2), TM KP (2) → TM/Panen/Angkutan, TBM II KP (3), TBM III KP (1), Bibitan KP (2) |
| BN | Produksi Binanga, TM Binanga, TBM II Binanga |
| JM | Produksi Janji Matogu (3), TM JM |
| KP-Ternak | Ternak KP (1) |
| Gaji & Biaya Umum | Templat `RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx` berlaku untuk **KP, KP-Ternak, BN, JM, SS** (K-41). Berkas di `DOCS/data` masih **kosong**: impor dilakukan bila tiap unit mengirim templat yang sudah diisi (X-04); bila belum, diisi lewat layar *Gaji & Biaya Umum* |
| SS | Belum ada berkas produksi/TM → diisi lewat form; Gaji & Biaya Umum mengikuti baris di atas |
| HO | **Format templat HO belum ada** (K-12) → tidak diimpor di Sprint 2; diisi lewat form/grid nominal HO |

Langkah:
1. **Dry run** tanpa `--simpan`, per unit: `rkap:impor-data-sumber --sebagai=<Manajer Keuangan> --unit=<kode>`.
   Catat untuk setiap berkas: baris terbaca, temuan galat/peringatan, ERR-IMP-10, uraian tak terpeta, dan
   **Total Excel vs Total hitung per pusat biaya**.
2. **Bersihkan** batch lama yang tertahan (`--bersihkan`) dan data impor KP yang selisih (TBM II, Bibitan) sesuai
   hasil S2-20. Penggantian data lewat jalur impor (baris impor lama diganti), bukan hapus langsung di database.
3. **Pemetaan oleh manusia:** temuan ERR-IMP-10 (bahan tidak cocok) dan usulan sub-kategori PDO diselesaikan
   Manajer Keuangan di layar Impor Excel. Opsi `--konfirmasi` **tidak** dipakai untuk peringatan selisih
   nilai/tarif (S2-20 butir 4).
4. **Simpan** per berkas, lalu **rekonsiliasi**: total per pusat biaya di pohon anggaran = total Excel, atau
   selisihnya dijelaskan (mis. harga satuan master K-07) dan disetujui Manajer Keuangan.
5. Jalankan **Validasi unit** untuk BN, JM, KP, KP-Ternak; catat syarat SRS-33 yang belum terpenuhi.

Kriteria penerimaan:
1. Pohon anggaran KP berisi TM, Panen, Angkutan, TBM II, TBM III, dan Bibitan; BN dan JM berisi TM (dan TBM II
   untuk BN); KP-Ternak berisi Ternak; produksi BN/JM/KP terisi; Gaji & Biaya Umum terisi untuk unit yang
   templatnya sudah diterima.
2. Tabel rekonsiliasi **per unit × pusat biaya** (Total Excel, Total aplikasi, selisih, penyebab) dilampirkan
   di handover Sprint 2 dan disetujui pemilik produk.
3. Tidak ada batch berstatus tertahan/pratinjau yang tertinggal untuk unit di atas.
4. Semua impor tercatat di `audit_log` atas nama pengguna sungguhan (bukan pengguna sintetis).
5. Dijalankan di **staging** dulu; impor ke produksi hanya setelah rekonsiliasi staging disetujui.

### S2-24 · Gaji & Biaya Umum untuk KP-Ternak — 3 poin
Acuan: **K-41** · mockup `#/umum/KP-Ternak` · PRD FR-RKP-11, BR-TRK-01 · SRS-09 (unit `ternak`: `TRN`, `PTR`, `GSK`,
`BUM`, `INN`), SRS-09a (`GSK`/`BUM` unit ternak → pos `T`).
Kriteria penerimaan:
1. Unit ternak boleh memiliki pusat biaya `GSK`/`BUM` (ERR-RKP-02 tidak lagi menolak); unit ternak yang dibuka
   untuk tahun anggaran mendapat kedua pusat biaya itu.
2. Layar *Gaji & Biaya Umum* menampilkan pilihan unit **KP, KP-Ternak, BN, JM, SS** (bukan HO, bukan proyek), dengan
   keterangan pos sesuai jenis unit (A6 kebun / T ternak), mengikuti mockup.
3. Pos anggaran default `GSK`/`BUM` pada unit ternak = `T`; Anggaran Tahunan filter Ternak menampilkannya di pos T.
4. Impor templat Biaya Umum (`biaya_umum`) diterima untuk KP-Ternak.
5. Uji: SRS-09 ternak + GSK/BUM, SRS-09a pos T, API biaya umum untuk unit ternak, Vitest pilihan unit.

### S2-25 · Impor data awal Sosa — 3 poin · prioritas 1
**Konteks:** berkas RKAP Sosa 2027 (Produksi, TM berisi Pemeliharaan TM/Panen/Angkutan, TBM I) diterima 14 Des 2026 dan
diperiksa arsitek. Parser membaca ketiganya tanpa temuan tingkat berkas (57 baris TM, 22 Panen, 55 Angkutan, 54 TBM I,
produksi 2023–2027), tetapi belum bisa di-seed. Acuan: **K-44**, dokumen *Hasil Pemeriksaan RKAP Kebun Sosa 2027*.
Bergantung pada **X-05** (master blok Sosa di Aplikasi Panen) dan **X-06** (berkas revisi dari Manajer Kebun).

Temuan yang harus beres sebelum impor:
- **H1** — judul blok 2027 di lembar Produksi tertulis "DATA REALISASI …", sehingga `rencana_excel` = false dan 12 baris
  rencana 2027 ditolak ERR-IMP-01. Diperbaiki di berkas (X-06).
- **H2** — master blok Sosa di Aplikasi Panen masih 6 blok TM (I A–I F, 97,94 ha); Excel 5 blok TM (1A–1E, 64,51 ha)
  + blok TBM 2026 30 ha (X-05).
- **H3** — berkas Sosa belum ada di `ImporDataSumber::PETA`.
- Kesalahan rumus dan biaya salah tempat (R1–R6, S1–S2) diperbaiki di berkas; kacangan dipindah ke TBM I unit SS (K-44).

Kriteria penerimaan:
1. Tambah ketiga berkas Sosa revisi ke `ImporDataSumber::PETA` dengan unit `SS` (TBM I → pusat biaya `TBM1` unit SS):
   `RKAP Produksi Sosa Tahun  2027.xlsx`, `RKAP TM Sosa Tahun  2027.xlsx`, `RKAP TBM I  Sosa Tahun  2027.xlsx`
   di `DOCS/data/` (revisi 14 Des 2026; X-06 diterima sebagian — 11 temuan non-penghambat masih terbuka).
2. Catat pasangan kode blok Excel ↔ Aplikasi Panen di `database/data/alias_blok_areal.json` bila kodenya berbeda
   setelah X-05.
3. Dry run tanpa `--simpan` di staging; tabel rekonsiliasi Total Excel vs Total hitung per pusat biaya (TM, PNN, ANG,
   TBM1) dan rencana produksi 2027 (1.262.267 kg) dilampirkan di handover; selisih dijelaskan.
4. ERR-IMP-10 (bahan baru: Pastop, Decis, Metsulindo, NPK 15-15-6-4, Batu sungai, Sertu, Minyak gemuk, dll.)
   diselesaikan Manajer Keuangan di layar; `--konfirmasi` tidak dipakai untuk selisih nilai/tarif.
5. Tidak ada anggaran 2027 untuk SS-RPL (K-44). Impor ke produksi setelah rekonsiliasi disetujui pemilik produk.

### S2-21 · Status impor per berkas/pusat biaya per unit — 3 poin
Saat ini pengguna tidak tahu bagian mana yang belum diimpor (KP: TM, Panen, Angkutan, TBM III kosong tanpa
tanda apa pun). Kriteria penerimaan:
1. Layar *Impor Excel* per unit menampilkan daftar pusat biaya yang diharapkan untuk unit itu (SRS-09) dengan
   status: *belum ada data* / *diimpor (tanggal, berkas, total)* / *diisi lewat form* / *batch belum disimpan*.
2. Batch yang berhenti di pratinjau/konfirmasi ditandai jelas di riwayat dan di pohon anggaran ("1 batch belum
   disimpan").
3. Terhubung ke kolom *Kelengkapan* (S2-01).

### S2-22 · Label pos OPEX/CAPEX di pohon anggaran — 1 poin · ⚑ Mockup dulu
Pemeliharaan TBM dan Bibitan masuk **CAPEX** (C1/C2), TM/Panen/Angkutan masuk **OPEX** (A1–A6) sesuai K-35, tetapi
pohon anggaran tidak menunjukkannya. Arsitek menambahkan kode pos (mis. `A3`, `C1`) dan label OPEX/CAPEX di baris
pusat biaya/kelompok pada mockup `#/unit`; Claude Code mengikutinya.

---

## Epic G — Sisa keterbatasan Sprint 1

### S2-11 · Isi `pos_anggaran_default` kegiatan Pemeliharaan TM — 2 poin
Tanpa isian ini, kelompok Pemeliharaan TM masuk `belum_terpetakan` dan unit tidak pernah *siap*
(SRS-33 syarat 7). Seeder/perintah data dasar mengisi default A3/A4/A5 sesuai kriteria S1-01 butir 4, dapat
diubah ADMIN. Uji: unit KP dengan baris TM menjadi *siap* setelah syarat lain terpenuhi.

### S2-12 · Baris BIAYA arus kas: per pos atau per pusat — 3 poin · Bergantung
Mengikuti keputusan `issues/Isu_Arsitek_Baris_Biaya_Arus_Kas_Pos_vs_Pusat.md`. Bila diputuskan per pos
(PRD FR-LAP-07), ubah SRS-30 lalu kode; bila per pusat, cukup revisi PRD.

### S2-13 · Impor templat HO, pendapatan lain-lain, ternak — 5 poin · Bergantung
IS-08/K-12: dikerjakan setelah templat Excel diterima. **Format templat HO belum ada** (pemilik produk,
7 Des 2026). Sampai saat itu, ketiganya diisi lewat form (S2-09).

### S2-19 · Aturan K-40 di dokumen repo — 0 poin (arsitek)
Keputusan pemilik produk 7 Des 2026: **mockup acuan utama** (ubah mockup → PRD & SRS menyesuaikan) dan
**coding aplikasi hanya oleh Claude Code**. Diajukan sebagai PR dokumen **#15**. Kriteria penerimaan: PR #15
di-merge sebelum Sprint 2 dimulai agar Claude Code memakai aturan baru, termasuk menggantikan kalimat backlog
Sprint 1 "dokumen menang … mockup untuk tata letak".

---

## Keputusan yang sudah diambil (7 Des 2026)

Tidak ada keputusan yang tertunda. S2-06 dipilih dari master (K-42); S2-18 isian dihapus (K-43); templat Gaji &
Biaya Umum terisi diterima **minggu depan** (bagian Gaji & Biaya Umum S2-23 dikerjakan 14–18 Des); sprint dimulai
**hari ini**.

## Urutan kerja untuk Claude Code

1. **Increment 1 — tampilan dasar (P1):** S2-14, lalu S2-03, S2-16.
2. **Increment 2 — impor data awal (P1):** S2-20 (investigasi → perbaikan), S2-11, S2-24, lalu S2-23 di staging (bagian Gaji & Biaya Umum menunggu X-04, minggu ke-2). S2-25 (Sosa) setelah X-05 dan X-06 diterima.
3. **Increment 3 — dasbor & asumsi:** S2-01, S2-02, S2-15, S2-17, S2-18, S2-10.
4. **Increment 4 — input lewat form:** S2-07, S2-06, S2-09, S2-21.
5. **Cadangan:** S2-05 (temuan UAT), lalu S2-04, S2-08, S2-22 bila kapasitas tersisa.

Satu increment = satu branch = satu PR ke `main`, dengan tangkapan layar layar yang berubah dibandingkan mockup.

## Lampiran — Harga TBS rata-rata 2026 (acuan penetapan harga 2027)

Sumber: MCP `barumun-panen` `get_harga_tbs_trend`, 1 Jan – 7 Des 2026. Rata-rata tertimbang berat netto,
**bulan dengan harga Rp 0 tidak dihitung** (lihat X-03).

| Kebun | Rata-rata tertimbang 2026 | Rata-rata Jul–Des | Bulan berharga | Tonase berharga |
| :--- | ---: | ---: | :---: | :---: |
| Kota Pinang | Rp 3.148/kg | Rp 3.066 | 11/12 | 95 % dari 3.217 ton |
| Sosa | Rp 3.024/kg | Rp 2.930 | 11/12 | 94 % dari 1.309 ton |
| Binanga | Rp 3.020/kg | Rp 2.953 | 10/12 | 90 % dari 521 ton |
| Janji Matogu | Rp 2.874/kg | Rp 2.871 | 8/11 | 90 % dari 92 ton |

**X-03:** harga transaksi tercatat Rp 0 padahal ada tonase: Februari (KP, SS, BN), Januari (BN), Januari–Maret (JM).
Tim Aplikasi Panen diminta melengkapi agar realisasi pendapatan (K-19/K-23) dan acuan harga akurat.
