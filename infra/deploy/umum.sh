#!/usr/bin/env bash
# SRS-01/22/35: fungsi bersama untuk rilis dan pengembalian di server.
# Di-source oleh rilis.sh dan kembalikan.sh; tidak dijalankan sendiri.

# Perintah git yang aman dipakai pada checkout milik pengguna lain.
git_rkap() {
  if [ -w .git ]; then
    git -c safe.directory="$PWD" "$@"
  else
    sudo -n git -c safe.directory="$PWD" "$@"
  fi
}

# Pasang dependensi dan bangun API, web, dan MCP dari lockfile (SRS-01).
bangun() {
  ( cd apps/api && composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader )
  ( cd apps/web && npm ci && npm run build )
  ( cd apps/mcp && npm ci && npm run build )
}

# Segarkan cache Laravel dan mulai ulang layanan yang namanya diatur lewat variabel repositori.
muat_ulang() {
  ( cd apps/api && php artisan config:cache && php artisan route:cache && php artisan view:cache )
  for unit in "${SERVICE_API:-}" "${SERVICE_WORKER:-}" "${SERVICE_SCHEDULER:-}" "${SERVICE_MCP:-}"; do
    [ -n "$unit" ] || continue
    echo "Memulai ulang $unit"
    sudo -n systemctl restart "$unit"
  done
}

# Satu URL dianggap sehat bila menjawab 200 (terbuka) atau 401 (butuh token tetapi rute hidup).
cek_url() {
  local url="$1" nama="$2" kode
  if [ -z "$url" ]; then
    echo "Lewati cek $nama (URL tidak diatur)."
    return 0
  fi
  for i in $(seq 1 20); do
    kode="$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$url" || true)"
    case "$kode" in
      200 | 401)
        echo "$nama sehat (HTTP $kode)"
        return 0
        ;;
    esac
    echo "menunggu $nama (${i}/20, HTTP ${kode})…"
    sleep 3
  done
  echo "::error::$nama tidak sehat setelah 60 detik ($url)."
  return 1
}

sehat() {
  cek_url "${API_HEALTH_URL:-}" API && cek_url "${MCP_HEALTH_URL:-}" MCP
}

# Catat rilis aktif dan rilis sebelumnya agar `kembalikan.sh` tahu tujuan bawaannya.
catat_rilis() {
  local baru="$1" lama="$2"
  mkdir -p .rilis
  printf '%s\n' "$lama" > .rilis/SEBELUMNYA
  printf '%s\n' "$baru" > .rilis/RILIS_AKTIF
}
