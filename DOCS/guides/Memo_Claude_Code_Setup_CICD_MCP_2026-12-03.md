# Memo untuk Claude Code — Lanjutkan setup CI/CD 3 repo MCP Barumun

**Tanggal:** 2026-12-03
**Dari:** sesi Claude (claude.ai) yang memasang workflow CI/CD
**Untuk:** Claude Code di laptop Gunanda (yang memegang akses SSH ke server MCP)

## 1. Konteks

Server MCP Barumun berjalan di server AWS `54.206.23.51`, masing-masing sebagai container Docker Compose di
`/var/www/<repo>`, di belakang nginx `mcp.barumun-plantation.com`. Ada tiga repo privat:

| Repo | Folder server (asumsi) | Port host (dari `docker-compose.yml` di repo) | Status |
|---|---|---|---|
| `gunandasrg-halotec/mcp-panen` | `/var/www/mcp-panen` | 18084 | PR #1 sudah di-merge (`25a4c93`), **belum ter-deploy** |
| `gunandasrg-halotec/mcp-pmo` | `/var/www/mcp-pmo` | 8081 | PR #1 sudah di-merge (`a62d118`), **belum ter-deploy** |
| `gunandasrg-halotec/mcp-pdo` | `/var/www/mcp-pdo` | 8080 | PR #1 masih terbuka (menunggu perbaikan `is_active`); main aman di-deploy ulang |

README `mcp-panen` menyebut PMO di port 18081 dan PDO di port 18082, padahal compose di repo memakai 8081 dan 8080.
Cek port yang sebenarnya dipakai di server sebelum rilis.

## 2. Yang sudah dikerjakan

Di ketiga repo sudah di-push `.github/workflows/ci.yml` dan `.github/workflows/deploy.yml` (commit `a1b502f` di
mcp-pdo, `a2f2dd5` di mcp-panen, `0b947c0` di mcp-pmo).

- **CI** (push ke main, PR, manual): `npm ci` → `npm run build` → `npm test --if-present` → `docker build`.
  Sudah **lulus** di ketiga repo.
- **CD** (otomatis setelah CI main lulus, atau manual *Actions → CD → Run workflow*). Urutannya:
  1. Kode dikirim sebagai git bundle lewat SSH ke `/tmp/<repo>-rilis.bundle`.
  2. Di `DEPLOY_DIR`: `git fetch` bundle → `git reset --hard <sha>` → `docker compose up -d --build`.
  3. Port dibaca dari `docker-compose.yml` di server, lalu `curl http://127.0.0.1:<port>/healthz` (20 × 3 detik).
  4. Kalau tidak sehat, otomatis `reset` ke commit sebelumnya lalu build ulang.
  5. Rilis dibatalkan kalau ada perubahan lokal pada file yang dilacak git di server. `.env` (untracked) tidak disentuh.
  6. Kalau user tidak punya akses `docker`/`.git`, workflow memakai `sudo -n` (sudo tanpa kata sandi).
- CD pertama di ketiga repo **gagal** di langkah "Pastikan konfigurasi terisi", karena secret dan variable SSH
  belum ada. Ini memang diharapkan.

## 3. Tugas kamu

Kerjakan berurutan dan laporkan hasil tiap langkah. **Jangan** menulis kunci privat, token, atau isi `.env` ke chat,
commit, maupun log.

1. **Siapkan kunci deploy khusus CI** (disarankan, jangan pakai kunci pribadi):
   - `ssh-keygen -t ed25519 -N "" -C "github-actions-mcp-deploy" -f ~/.ssh/mcp_deploy_ci`
   - Tambahkan `~/.ssh/mcp_deploy_ci.pub` ke `~/.ssh/authorized_keys` user deploy di server.
   - Uji: `ssh -i ~/.ssh/mcp_deploy_ci <user>@54.206.23.51 'docker ps --format "{{.Names}}"'`.

   Kalau Gunanda memilih memakai kunci yang sudah ada, ikuti keputusannya.

2. **Periksa server** untuk ketiga folder:
   - Folder ada dan berupa repo git: `git -C /var/www/<repo> rev-parse HEAD`.
   - Tidak ada perubahan lokal pada file yang dilacak: `git -C /var/www/<repo> status --porcelain --untracked-files=no`.
     Kalau ada (misalnya port diubah langsung di server), **berhenti dan laporkan ke Gunanda**. Jangan di-reset;
     putuskan bersama dulu apakah perubahan itu dipindah ke repo.
   - User deploy bisa menjalankan `docker` (atau `sudo -n docker`), bisa menulis ke `.git`, dan bisa memakai `curl`.
   - Port di `docker-compose.yml` server cocok dengan `proxy_pass` di nginx `mcp.barumun-plantation.com`.

3. **Isi secret dan variable** di ketiga repo, atau sekali di level organisasi kalau tersedia:
   ```bash
   for r in mcp-pdo mcp-panen mcp-pmo; do
     R=gunandasrg-halotec/$r
     gh secret set SSH_PRIVATE_KEY -R $R < ~/.ssh/mcp_deploy_ci
     ssh-keyscan -t ed25519,ecdsa,rsa 54.206.23.51 2>/dev/null | gh secret set SSH_KNOWN_HOSTS -R $R
     gh variable set SSH_HOST -R $R -b 54.206.23.51
     gh variable set SSH_USER -R $R -b <user-deploy>
     # gh variable set DEPLOY_DIR -R $R -b <folder>   # hanya bila bukan /var/www/<repo>
   done
   ```
   Cocokkan sidik jari hasil `ssh-keyscan` dengan `~/.ssh/known_hosts` laptop sebelum disimpan.

4. **Sebelum rilis Panen:** jalankan `npm audit --omit=dev` di `mcp-panen` dan laporkan temuannya ke Gunanda.
   Lanjutkan rilis hanya bila Gunanda setuju.

5. **Jalankan CD**, satu per satu, dan pantau sampai selesai:
   ```bash
   gh workflow run CD -R gunandasrg-halotec/mcp-pmo
   gh run watch -R gunandasrg-halotec/mcp-pmo $(gh run list -R gunandasrg-halotec/mcp-pmo -w CD -L 1 --json databaseId -q '.[0].databaseId')
   ```
   Ulangi untuk `mcp-panen`. Untuk `mcp-pdo` boleh dijalankan sebagai uji pipeline; yang ter-deploy hanya `main`
   yang sekarang, PR #1 belum ikut.

6. **Verifikasi setelah rilis:**
   - Commit di server = commit di main: `git -C /var/www/<repo> rev-parse --short HEAD`.
   - `curl -s http://127.0.0.1:<port>/healthz` sehat, dan endpoint publik di nginx menjawab `initialize`.
   - Tool baru muncul di `tools/list`:
     - Panen: `list_blok`, `list_hari_libur`, `list_tarif_pekerjaan`, `get_realisasi_bulanan`.
     - PMO: `get_wbd`, `get_realisasi_biaya_bulanan`.
   - Uji cepat:
     - `get_realisasi_bulanan {unit:"KP", tahun:2026}`: bulan 10 harus memberi `kg_netto` ≈ 332.170 dan
       `pendapatan_sp` ≈ Rp 1.023.991.940.
     - `get_wbd {project:"sosa"}` mengembalikan kelompok dan item.
     - `get_realisasi_biaya_bulanan {project:"sosa", tahun:2026}`: totalnya sama dengan
       `budget_vs_realization {project:"sosa", tahun:2026}.total_biaya_realisasi`.
     - `list_projects` tetap jalan. PR PMO mengubahnya agar membaca per halaman dan butuh `meta.total` dari API PMO;
       kalau gagal, laporkan karena semua tool PMO ikut terdampak.

7. **Laporkan ke Gunanda:**
   - Status CD tiap repo dan commit yang berjalan di server.
   - Hasil verifikasi dan temuan `npm audit`.
   - Hal yang menyimpang dari memo ini.

## 4. Batasan

- Jangan mengubah `.env`, konfigurasi nginx, atau container lain di server tanpa persetujuan Gunanda.
- Jangan menyentuh deploy RKAP. RKAP di-deploy manual oleh tim pengembang.
- Kalau workflow perlu diubah (misalnya folder atau cara cek kesehatan berbeda dari asumsi), ubah lewat PR ke repo
  terkait, bukan dengan menyunting server langsung.
