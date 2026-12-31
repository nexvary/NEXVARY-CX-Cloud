#!/usr/bin/env bash
# Run inside a disposable network-none Linux test container with local PostgreSQL.
set -euo pipefail
umask 077
[[ "${APP_ENV:-}" == testing && "${DB_DATABASE:-}" == rc3_final_test && -x /tmp/minio && -z "$(ls /sys/class/net | grep -vx lo || :)" ]] || exit 2
export CX_MINIO_RUN
CX_MINIO_RUN=$(mktemp -d)
export CX_MINIO_ISOLATED=yes
export CX_MINIO_LAB_USER CX_MINIO_LAB_PASSWORD
CX_MINIO_LAB_USER=$(php -r 'echo bin2hex(random_bytes(10));')
CX_MINIO_LAB_PASSWORD=$(php -r 'echo bin2hex(random_bytes(24));')
pid=
stop() {
    if [[ -n "$pid" ]]; then
        kill "$pid"
        wait "$pid" || [[ $? == 143 ]]
        pid=
    fi
}
cleanup() {
    stop
    rm -rf -- "$CX_MINIO_RUN"
}
trap cleanup EXIT
start() {
    MINIO_ROOT_USER="$CX_MINIO_LAB_USER" MINIO_ROOT_PASSWORD="$CX_MINIO_LAB_PASSWORD" MINIO_BROWSER=off MINIO_UPDATE=off \
        /tmp/minio server --address 127.0.0.1:19000 "$CX_MINIO_RUN/data" >"$CX_MINIO_RUN/log" 2>&1 &
    pid=$!
    for n in {1..100}; do
        kill -0 "$pid" || exit 3
        if curl -fs --noproxy '*' http://127.0.0.1:19000/minio/health/ready >/dev/null; then return; fi
        sleep .1
    done
    exit 4
}
start
printf 'user = "%s:%s"\n' "$CX_MINIO_LAB_USER" "$CX_MINIO_LAB_PASSWORD" |
    curl --config - --noproxy '*' -fsS --aws-sigv4 aws:amz:us-east-1:s3 -X PUT http://127.0.0.1:19000/rc3-recordings >/dev/null
php vendor/bin/pest tests/Feature/RecordingRetentionTest.php --filter='recovers encrypted replica' &
test_pid=$!
for phase in down up stop restart; do
    until [[ -e "$CX_MINIO_RUN/$phase" ]]; do
        if ! kill -0 "$test_pid" 2>/dev/null; then wait "$test_pid"; exit 5; fi
        sleep .1
    done
    case $phase in down|stop) stop ;; *) start ;; esac
    touch "$CX_MINIO_RUN/$phase.ok"
done
wait "$test_pid"
