#!/bin/bash
set -euo pipefail
[[ -f /.dockerenv && ${DB_DATABASE:-} == queue_lab && ${DB_HOST:-} == /tmp ]] || exit 1
umask 077
mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache
openssl rand -hex 32 >/tmp/esl
echo "APP_KEY=base64:$(openssl rand -base64 32)" >.env
echo "FREESWITCH_ESL_PASSWORD=$(cat /tmp/esl)" >>.env
export PATH=/usr/lib/postgresql/17/bin:$PATH
export PGHOST=/tmp PGPORT=55791 PGUSER=postgres
runuser -u postgres -- initdb -D /tmp/queue-pg --auth-local=trust --auth-host=reject --locale=C.UTF-8 >/dev/null
runuser -u postgres -- pg_ctl -D /tmp/queue-pg -o "-k /tmp -p 55791 -c listen_addresses=''" -l /tmp/queue-pg/log start
createdb queue_lab
php artisan migrate --force >/dev/null
