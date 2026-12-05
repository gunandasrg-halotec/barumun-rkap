#!/usr/bin/env bash
# SRS-01/35: pengembalian rilis sisi server. Dipanggil oleh .github/workflows/rollback.yml lewat SSH.
#
# Mengembalikan kode, hasil build web, dan gambar API ke SHA tujuan (kosong = isi .rilis/SEBELUMNYA).
# Hanya tiga rilis terakhir yang masih punya gambar dan dist di server. Migrasi basis data TIDAK
# dibatalkan: rilis lama harus dapat berjalan di atas skema yang lebih baru (migrasi hanya bertambah).
# Bila skema benar-benar harus turun, pulihkan dari .rilis/sebelum-<sha>.sql.gz atau runbook SRS-36.
#
# Variabel wajib : DIR
# Variabel pilihan: TUJUAN, API_HEALTH_URL, MCP_HEALTH_URL,
#                   SERVICE_WORKER, SERVICE_SCHEDULER, SERVICE_MCP
set -euo pipefail

: "${DIR:?Folder deploy wajib diisi}"

SKRIP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=infra/deploy/umum.sh
. "$SKRIP_DIR/umum.sh"

cd "$DIR"

TUJUAN="${TUJUAN:-}"
if [ -z "$TUJUAN" ]; then
  [ -f .rilis/SEBELUMNYA ] || { echo "::error::Tidak ada .rilis/SEBELUMNYA di $DIR; sebutkan SHA tujuan."; exit 1; }
  TUJUAN="$(cat .rilis/SEBELUMNYA)"
fi

git_rkap rev-parse --verify --quiet "${TUJUAN}^{commit}" >/dev/null \
  || { echo "::error::Commit ${TUJUAN} tidak ada di $DIR."; exit 1; }
TUJUAN="$(git_rkap rev-parse "$TUJUAN")"

[ -f ".rilis/web-${TUJUAN}.tar.gz" ] && docker image inspect "${GAMBAR}:${TUJUAN}" >/dev/null 2>&1 || {
  echo "::error::Gambar atau hasil build web untuk ${TUJUAN} tidak ada lagi di server (hanya tiga rilis terakhir disimpan)."
  echo "::error::Jalankan Actions → CD → Run workflow dengan SHA itu sebagai gantinya."
  exit 1
}

SEKARANG="$(git_rkap rev-parse HEAD)"
if [ "$TUJUAN" = "$SEKARANG" ]; then
  echo "Sudah berada di ${TUJUAN}; tidak ada yang dikembalikan."
  exit 0
fi

echo "Mengembalikan ${SEKARANG} → ${TUJUAN}"
echo "::warning::Migrasi basis data tidak dibatalkan."
git_rkap reset -q --hard "$TUJUAN"
pasang_web "$TUJUAN"
jalankan_api "$TUJUAN"
muat_ulang
jalankan_pekerja "$TUJUAN"

if sehat; then
  catat_rilis "$TUJUAN" "$SEKARANG"
  echo
  echo "Pengembalian ke ${TUJUAN} sehat."
  exit 0
fi

echo "::error::Rilis ${TUJUAN} tidak sehat — periksa server."
docker logs --tail 80 "$KONTAINER" 2>&1 | tail -80 || true
exit 1
