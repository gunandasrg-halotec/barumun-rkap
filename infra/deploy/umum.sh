#!/usr/bin/env bash
# SRS-01/22/35: fungsi bersama untuk rilis dan pengembalian di server bersama Barumun.
# Di-source oleh rilis.sh dan kembalikan.sh; tidak dijalankan sendiri.
#
# API berjalan sebagai kontainer `rkap-api` dari gambar `rkap-api:<sha>` pada jaringan
# `rkap-private` (bersama `rkap-db` dan `rkap-redis`); web disajikan nginx dari apps/web/dist.
# Gambar dan dist dibangun di GitHub — server hanya punya sisa RAM ±0,9 GB.

KONTAINER="${KONTAINER:-rkap-api}"
GAMBAR="${GAMBAR:-rkap-api}"
JARINGAN="${JARINGAN:-rkap-private}"
PORT_API="${PORT_API:-18480}"

git_rkap() {
  if [ -w .git ]; then
    git -c safe.directory="$PWD" "$@"
  else
    sudo -n git -c safe.directory="$PWD" "$@"
  fi
}

# Tag gambar yang sedang dipakai kontainer, mis. "98ab5eb" dari "rkap-api:98ab5eb".
tag_berjalan() {
  docker inspect "$KONTAINER" --format '{{.Config.Image}}' 2>/dev/null | sed "s|^${GAMBAR}:||"
}

# Jalankan ulang kontainer API pada tag tertentu. `.env` server tetap jadi sumber konfigurasi.
jalankan_api() {
  local tag="$1"
  docker image inspect "${GAMBAR}:${tag}" >/dev/null 2>&1 || {
    echo "::error::Gambar ${GAMBAR}:${tag} tidak ada di server."
    return 1
  }
  docker rm -f "$KONTAINER" >/dev/null 2>&1 || true
  docker run -d --name "$KONTAINER" --restart unless-stopped \
    --network "$JARINGAN" -p "127.0.0.1:${PORT_API}:80" \
    --env-file "$PWD/apps/api/.env" "${GAMBAR}:${tag}" >/dev/null
  # Server MCP tiap aplikasi punya jaringan Docker sendiri dan hanya membuka port ke loopback
  # host, yang tidak terjangkau dari kontainer ini. Sambungkan agar MCP_*_URL berbentuk
  # http://mcp-<aplikasi>:8080/mcp dapat dipakai (K-20: data lintas aplikasi hanya lewat MCP).
  for jaringan in ${JARINGAN_TAMBAHAN:-}; do
    docker network connect "$jaringan" "$KONTAINER" 2>/dev/null \
      && echo "Tersambung ke jaringan ${jaringan}." \
      || echo "::warning::Jaringan ${jaringan} tidak dapat disambungkan; integrasi MCP terkait akan gagal."
  done
  echo "Kontainer ${KONTAINER} berjalan pada ${GAMBAR}:${tag}."
}

# Sambungkan satu kontainer ke jaringan server MCP (lihat jalankan_api).
sambungkan_jaringan() {
  local nama="$1" jaringan
  for jaringan in ${JARINGAN_TAMBAHAN:-}; do
    docker network connect "$jaringan" "$nama" 2>/dev/null || true
  done
}

# README langkah 5: antrean dan penjadwal wajib berjalan. Tanpa keduanya impor Excel mengendap
# di antrean tanpa pesan galat, ekspor tidak pernah jadi, notifikasi persetujuan tidak terkirim,
# dan sinkron referensi per jam (JOB-02) tidak pernah jalan. Keduanya memakai gambar, `.env`,
# dan jaringan yang sama dengan API supaya tidak bisa berbeda versi dengan kode yang melayani.
jalankan_pekerja() {
  local tag="$1" nama perintah
  for nama in "${KONTAINER}-worker" "${KONTAINER}-scheduler"; do
    docker rm -f "$nama" >/dev/null 2>&1 || true
  done

  docker run -d --name "${KONTAINER}-worker" --restart unless-stopped \
    --network "$JARINGAN" --env-file "$PWD/apps/api/.env" "${GAMBAR}:${tag}" \
    php artisan queue:work --queue=default --timeout=60 --tries=3 --max-time=3600 >/dev/null
  sambungkan_jaringan "${KONTAINER}-worker"

  docker run -d --name "${KONTAINER}-scheduler" --restart unless-stopped \
    --network "$JARINGAN" --env-file "$PWD/apps/api/.env" "${GAMBAR}:${tag}" \
    php artisan schedule:work >/dev/null
  sambungkan_jaringan "${KONTAINER}-scheduler"

  echo "Worker dan scheduler berjalan pada ${GAMBAR}:${tag}."
}

# Keduanya sehat bila prosesnya masih hidup beberapa detik setelah dijalankan: kesalahan
# konfigurasi (mis. Redis tidak terjangkau) membuat kontainer langsung berhenti.
pekerja_sehat() {
  local nama status gagal=0
  sleep 5
  for nama in "${KONTAINER}-worker" "${KONTAINER}-scheduler"; do
    status="$(docker inspect "$nama" --format '{{.State.Status}}' 2>/dev/null || echo tidak-ada)"
    if [ "$status" = 'running' ]; then
      echo "$nama sehat."
    else
      echo "::error::$nama tidak berjalan (status: $status)."
      docker logs --tail 20 "$nama" 2>&1 | tail -20 || true
      gagal=1
    fi
  done
  return "$gagal"
}

# Migrasi dan cache dijalankan di dalam kontainer (server tidak punya PHP 8.4).
#
# Role runtime RKAP sengaja tidak punya izin DDL (README langkah 1), jadi migrasi memakai
# kredensial terpisah bila `DB_MIGRASI_USERNAME` ada di `apps/api/.env`. Kredensial itu hanya
# hidup selama perintah ini dan tidak ikut ke kontainer yang melayani permintaan.
migrasi() {
  local u p
  u="$(sed -n 's/^DB_MIGRASI_USERNAME=//p' apps/api/.env | tail -1 | tr -d "\"'" | tr -d '\r')"
  if [ -z "$u" ]; then
    docker exec "$KONTAINER" php artisan migrate --force
    return
  fi
  p="$(sed -n 's/^DB_MIGRASI_PASSWORD=//p' apps/api/.env | tail -1 | tr -d "\"'" | tr -d '\r')"
  echo "Migrasi memakai kredensial DDL terpisah (${u})."
  # Sandi lewat stdin, bukan argumen: server ini dipakai bersama dan `ps` terbaca siapa saja.
  printf '%s' "$p" | docker exec -i -e DB_USERNAME="$u" "$KONTAINER" \
    sh -c 'read -r DB_PASSWORD; export DB_PASSWORD; php artisan migrate --force'
}

muat_ulang() {
  docker exec "$KONTAINER" php artisan config:cache
  docker exec "$KONTAINER" php artisan route:cache
  # API RKAP tidak memakai Blade; gambar tidak selalu punya resources/views.
  docker exec "$KONTAINER" test -d resources/views \
    && docker exec "$KONTAINER" php artisan view:cache \
    || echo "Lewati view:cache (tidak ada resources/views)."
  for unit in "${SERVICE_WORKER:-}" "${SERVICE_SCHEDULER:-}" "${SERVICE_MCP:-}"; do
    [ -n "$unit" ] || continue
    echo "Memulai ulang $unit"
    sudo -n systemctl restart "$unit"
  done
}

# Pasang hasil build web untuk tag tertentu (nginx menyajikannya langsung).
pasang_web() {
  local tag="$1" berkas=".rilis/web-$1.tar.gz"
  [ -f "$berkas" ] || { echo "::error::Hasil build web untuk ${tag} tidak ada di $PWD/.rilis."; return 1; }
  rm -rf apps/web/dist
  tar -xzf "$berkas"
  echo "apps/web/dist untuk ${tag} terpasang."
}

simpan_web() {
  local tag="$1" sumber="$2"
  mkdir -p .rilis
  cp -f "$sumber" ".rilis/web-${tag}.tar.gz"
  ls -1t .rilis/web-*.tar.gz 2>/dev/null | tail -n +4 | xargs -r rm -f
}

# API sehat bila menjawab 401 untuk permintaan JSON tanpa token (rute dan kerangka hidup).
# Tanpa header Accept, Laravel mengalihkan ke rute `login` yang tidak ada dan menjawab 500.
# X-Forwarded-Proto meniru nginx: tanpa itu KeamananTransport (SRS-35) menjawab 403 untuk setiap
# permintaan loopback, sehingga cek kesehatan tidak akan pernah lulus.
cek_url() {
  local url="$1" nama="$2" kode
  if [ -z "$url" ]; then
    echo "Lewati cek $nama (URL tidak diatur)."
    return 0
  fi
  for i in $(seq 1 20); do
    kode="$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' \
      -H 'X-Forwarded-Proto: https' --max-time 5 "$url" || true)"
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
  cek_url "${API_HEALTH_URL:-http://127.0.0.1:${PORT_API}/api/v1/me}" API \
    && cek_url "${MCP_HEALTH_URL:-}" MCP
}

catat_rilis() {
  mkdir -p .rilis
  printf '%s\n' "$2" > .rilis/SEBELUMNYA
  printf '%s\n' "$1" > .rilis/RILIS_AKTIF
}

# Simpan tiga gambar terakhir saja (disk server ±11 GB, satu gambar ±724 MB).
pangkas_gambar() {
  docker images "$GAMBAR" --format '{{.Tag}}\t{{.CreatedAt}}' \
    | sort -k2 -r | tail -n +4 | cut -f1 \
    | while read -r t; do [ -n "$t" ] && docker rmi "${GAMBAR}:${t}" >/dev/null 2>&1 || true; done
}
