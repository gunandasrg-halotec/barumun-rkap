#!/bin/sh
# SRS-36: uji pulih cadangan dasar + WAL pada PostgreSQL 15 sementara.
set -eu

nama="rkap-pitr-$(date +%s)-$$"
asal="$nama-asal"
pulih="$nama-pulih"
volume="$nama-data"
image=postgres:15-alpine

bersihkan() {
    docker rm -f -v "$pulih" "$asal" >/dev/null 2>&1 || :
    docker volume rm "$volume" >/dev/null 2>&1 || :
}
trap bersihkan EXIT
trap 'exit 1' HUP INT TERM

sql() {
    docker exec -u postgres "$1" psql -X -qAt -v ON_ERROR_STOP=1 -d rkap -c "$2"
}

tunggu() {
    kontainer="$1"
    kueri="$2"
    hasil="$3"
    for i in $(seq 1 60); do
        if [ "$(sql "$kontainer" "$kueri" 2>/dev/null || :)" = "$hasil" ]; then
            return
        fi
        sleep 1
    done
    docker logs "$kontainer" >&2
    echo "Tenggat verifikasi terlewati: $kontainer" >&2
    exit 1
}

docker volume create "$volume" >/dev/null
docker run -d --name "$asal" --network none -v "$volume:/drill" \
    -e POSTGRES_DB=rkap -e POSTGRES_HOST_AUTH_METHOD=trust "$image" -c listen_addresses= \
    -c archive_mode=on -c "archive_command=cp %p /drill/wal/%f" >/dev/null
tunggu "$asal" "SELECT current_setting('archive_mode')" on
docker exec "$asal" sh -ec 'mkdir /drill/wal /drill/base && chown postgres:postgres /drill/wal /drill/base'
sql "$asal" 'CREATE TABLE penanda (kejadian text); INSERT INTO penanda VALUES ('"'"'sebelum_cadangan'"'"');'
docker exec -u postgres "$asal" pg_basebackup -D /drill/base -X stream --checkpoint=fast
docker exec -u postgres "$asal" pg_verifybackup /drill/base
sql "$asal" "INSERT INTO penanda VALUES ('sebelum_target');"
sql "$asal" "SELECT pg_create_restore_point('rkap_pitr_target');" >/dev/null
sql "$asal" "INSERT INTO penanda VALUES ('setelah_target');"
wal=$(sql "$asal" 'SELECT pg_walfile_name(pg_switch_wal());')
for i in $(seq 1 60); do
    docker exec "$asal" test -s "/drill/wal/$wal" && break
    sleep 1
done
docker exec "$asal" test -s "/drill/wal/$wal"

docker exec -u postgres "$asal" sh -ec "cat >> /drill/base/postgresql.auto.conf <<'CONF'
restore_command = 'cp /drill/wal/%f %p'
recovery_target_name = 'rkap_pitr_target'
recovery_target_action = 'promote'
CONF
touch /drill/base/recovery.signal"
docker run -d --name "$pulih" --network none -v "$volume:/drill" \
    -e PGDATA=/drill/base "$image" -c listen_addresses= -c archive_mode=off >/dev/null
tunggu "$pulih" 'SELECT pg_is_in_recovery()' f
[ "$(sql "$pulih" "SELECT string_agg(kejadian, ',' ORDER BY kejadian) FROM penanda")" = 'sebelum_cadangan,sebelum_target' ]
echo 'SRS-36: cadangan terverifikasi; WAL diputar ulang sampai target, perubahan setelah target tidak ikut.'
