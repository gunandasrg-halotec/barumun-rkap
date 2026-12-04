#!/usr/bin/env bash
# SRS-01/35/36: rilis sisi server. Dipanggil oleh .github/workflows/deploy.yml lewat SSH.
#
# Urutan: periksa checkout bersih → cadangan database → ambil kode dari git bundle → bangun →
# migrate --force → muat ulang layanan → cek kesehatan. Bila cek gagal, KODE dikembalikan ke
# commit sebelumnya; migrasi yang sudah berjalan TIDAK dibatalkan (pakai cadangan .rilis/).
#
# Variabel wajib : SHA, DIR
# Variabel pilihan: BUNDLE, LEWATI_CADANGAN, API_HEALTH_URL, MCP_HEALTH_URL,
#                   SERVICE_API, SERVICE_WORKER, SERVICE_SCHEDULER, SERVICE_MCP
set -euo pipefail

: "${SHA:?SHA commit rilis wajib diisi}"
: "${DIR:?Folder deploy wajib diisi}"
BUNDLE="${BUNDLE:-/tmp/rkap-rilis.bundle}"

# Fungsi bersama diambil dari sebelah skrip ini (CD mengirim keduanya ke /tmp),
# bukan dari checkout server, supaya rilis pertama pun tidak bergantung pada isi server.
SKRIP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=infra/deploy/umum.sh
. "$SKRIP_DIR/umum.sh"

cd "$DIR"

if [ -n "$(git_rkap status --porcelain --untracked-files=no)" ]; then
  echo "::error::Ada perubahan lokal pada berkas yang dilacak git di $DIR. Rilis dibatalkan agar tidak tertimpa:"
  git_rkap status --short --untracked-files=no
  exit 1
fi

PREV="$(git_rkap rev-parse HEAD)"
echo "Commit sebelumnya: $PREV"

# SRS-36: cadangan sebelum migrasi. Kredensial dibaca dari apps/api/.env milik server.
nilai_env() { sed -n "s/^$1=//p" apps/api/.env | tail -1 | tr -d "\"'" | tr -d '\r'; }
CADANGAN=''
if [ "${LEWATI_CADANGAN:-}" = 'true' ]; then
  echo "::warning::Cadangan dilewati atas permintaan (LEWATI_CADANGAN=true)."
else
  DB_N="$(nilai_env DB_DATABASE)"
  [ -n "$DB_N" ] || { echo "::error::DB_DATABASE tidak ditemukan di $DIR/apps/api/.env; rilis dibatalkan."; exit 1; }
  command -v pg_dump >/dev/null || { echo "::error::pg_dump tidak ada di server; pasang klien PostgreSQL 15 atau set LEWATI_CADANGAN=true."; exit 1; }
  mkdir -p .rilis
  CADANGAN=".rilis/sebelum-${SHA}.sql.gz"
  DB_H="$(nilai_env DB_HOST)"; DB_P="$(nilai_env DB_PORT)"; DB_U="$(nilai_env DB_USERNAME)"
  PGPASSWORD="$(nilai_env DB_PASSWORD)" pg_dump \
    -h "${DB_H:-127.0.0.1}" -p "${DB_P:-5432}" -U "${DB_U:-rkap}" \
    -d "$DB_N" --format=plain --no-owner | gzip > "$CADANGAN"
  echo "Cadangan: $DIR/$CADANGAN ($(du -h "$CADANGAN" | cut -f1))"
  # Simpan tiga cadangan terakhir saja.
  ls -1t .rilis/sebelum-*.sql.gz 2>/dev/null | tail -n +4 | xargs -r rm -f
fi

git_rkap fetch -q "$BUNDLE" rilis
git_rkap reset -q --hard "$SHA"
rm -f "$BUNDLE"

bangun
( cd apps/api && php artisan migrate --force )
muat_ulang

if sehat; then
  catat_rilis "$SHA" "$PREV"
  echo
  echo "Rilis ${SHA} sehat."
  exit 0
fi

echo "::error::Cek kesehatan gagal; kode dikembalikan ke ${PREV}."
echo "::warning::Migrasi yang sudah berjalan TIDAK dibatalkan. Cadangan: ${CADANGAN:+$DIR/$CADANGAN}${CADANGAN:-tidak dibuat}"
git_rkap reset -q --hard "$PREV"
bangun
muat_ulang
sehat || echo "::error::Rilis sebelumnya pun tidak sehat — periksa server."
exit 1
