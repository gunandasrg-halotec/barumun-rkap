#!/usr/bin/env bash
# SRS-01/35/36: rilis sisi server. Dipanggil oleh .github/workflows/deploy.yml lewat SSH.
#
# Urutan: periksa checkout bersih → cadangan database → ambil kode dari git bundle → pasang hasil
# build web → jalankan kontainer API pada gambar rilis → migrate --force → cek kesehatan.
# Bila cek gagal, kontainer dan web DIKEMBALIKAN ke rilis sebelumnya; migrasi yang sudah berjalan
# TIDAK dibatalkan (pakai cadangan .rilis/). Tidak ada build di server.
#
# Variabel wajib : SHA, DIR
# Variabel pilihan: BUNDLE, WEB, LEWATI_CADANGAN, API_HEALTH_URL, MCP_HEALTH_URL,
#                   SERVICE_WORKER, SERVICE_SCHEDULER, SERVICE_MCP, KONTAINER, GAMBAR, JARINGAN, PORT_API
set -euo pipefail

: "${SHA:?SHA commit rilis wajib diisi}"
: "${DIR:?Folder deploy wajib diisi}"
BUNDLE="${BUNDLE:-/tmp/rkap-rilis.bundle}"
WEB="${WEB:-/tmp/rkap-web.tar.gz}"

SKRIP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=infra/deploy/umum.sh
. "$SKRIP_DIR/umum.sh"

cd "$DIR"

if [ -n "$(git_rkap status --porcelain --untracked-files=no)" ]; then
  echo "::error::Ada perubahan lokal pada berkas yang dilacak git di $DIR. Rilis dibatalkan agar tidak tertimpa:"
  git_rkap status --short --untracked-files=no
  echo "::error::Commit perubahan itu ke repositori lebih dulu, atau buang dengan 'git checkout --' bila memang tidak dipakai."
  exit 1
fi

PREV="$(git_rkap rev-parse HEAD)"
PREV_TAG="$(tag_berjalan || true)"
echo "Commit sebelumnya: $PREV (gambar berjalan: ${PREV_TAG:-tidak ada})"

# SRS-36: cadangan sebelum migrasi, diambil dari kontainer basis data agar versi pg_dump cocok.
CADANGAN=''
if [ "${LEWATI_CADANGAN:-}" = 'true' ]; then
  echo "::warning::Cadangan dilewati atas permintaan (LEWATI_CADANGAN=true)."
else
  nilai_env() { sed -n "s/^$1=//p" apps/api/.env | tail -1 | tr -d "\"'" | tr -d '\r'; }
  DB_N="$(nilai_env DB_DATABASE)"; DB_U="$(nilai_env DB_USERNAME)"
  [ -n "$DB_N" ] || { echo "::error::DB_DATABASE tidak ditemukan di $DIR/apps/api/.env; rilis dibatalkan."; exit 1; }
  mkdir -p .rilis
  CADANGAN=".rilis/sebelum-${SHA}.sql.gz"
  docker exec "${KONTAINER_DB:-rkap-db}" pg_dump -U "${DB_U:-rkap}" -d "$DB_N" --format=plain --no-owner \
    | gzip > "$CADANGAN"
  echo "Cadangan: $DIR/$CADANGAN ($(du -h "$CADANGAN" | cut -f1))"
  ls -1t .rilis/sebelum-*.sql.gz 2>/dev/null | tail -n +4 | xargs -r rm -f
fi

git_rkap fetch -q "$BUNDLE" rilis
git_rkap reset -q --hard "$SHA"
rm -f "$BUNDLE"

# Simpan dulu hasil build web yang sedang berjalan, supaya pengembalian punya bahan.
if [ -d apps/web/dist ] && [ ! -f ".rilis/web-${PREV}.tar.gz" ]; then
  mkdir -p .rilis
  tar -czf ".rilis/web-${PREV}.tar.gz" apps/web/dist
  echo "apps/web/dist rilis berjalan disimpan sebagai .rilis/web-${PREV}.tar.gz."
fi

simpan_web "$SHA" "$WEB"
rm -f "$WEB"
pasang_web "$SHA"

# Setiap langkah naik dijalankan di dalam fungsi: kegagalannya harus masuk jalur pengembalian
# di bawah, bukan menghentikan skrip lewat `set -e` dan meninggalkan rilis setengah jadi.
naikkan() {
  jalankan_api "$SHA" || return 1
  migrasi || return 1
  muat_ulang || return 1
  jalankan_pekerja "$SHA" || return 1
  sehat || return 1
  pekerja_sehat || return 1
}

if naikkan; then
  catat_rilis "$SHA" "$PREV"
  pangkas_gambar
  echo
  echo "Rilis ${SHA} sehat."
  exit 0
fi

echo "::error::Rilis ${SHA} gagal (jalankan/migrasi/cache/kesehatan); dikembalikan ke ${PREV}."
echo "::warning::Migrasi yang sudah berjalan TIDAK dibatalkan. Cadangan: ${CADANGAN:+$DIR/}${CADANGAN:-tidak dibuat}"
docker logs --tail 80 "$KONTAINER" 2>&1 | tail -80 || true
git_rkap reset -q --hard "$PREV"
pasang_web "$PREV" || echo "::error::Hasil build web ${PREV} tidak tersimpan; web tetap pada rilis gagal."
if [ -n "$PREV_TAG" ]; then
  jalankan_api "$PREV_TAG" && muat_ulang && jalankan_pekerja "$PREV_TAG" && sehat \
    || echo "::error::Rilis sebelumnya pun tidak sehat — periksa server."
else
  echo "::error::Tidak ada gambar sebelumnya untuk dijalankan kembali."
fi
exit 1
