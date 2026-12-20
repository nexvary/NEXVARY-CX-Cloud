set -euo pipefail
image=$(docker build -q scripts/managed-web-lab)
lab=$(docker run --network none -d -w /work -e APP_ENV=testing -e CACHE_STORE=array -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_DATABASE=nexvary_cx_test -e DB_USERNAME=postgres -e CX_RECORDING_RACE_TEST=1 -e FREESWITCH_CONF_DIR=/tmp/conf "$image" sleep 600)
trap 'docker rm -f "$lab" >/dev/null' EXIT
git archive 0717ac55152df18f09052137c556361c4172a480 | docker exec -i "$lab" tar xf -
docker cp vendor "$lab":/work/vendor
docker cp docs/engineering/update17/lab/recovery.php "$lab":/work/recovery.php
docker cp docs/engineering/update17/lab/credit.pest "$lab":/work/tests/Feature/CreditWitnessTest.php
docker exec -i "$lab" sh -c "cat >>tests/Feature/CreditWitnessTest.php" <docs/engineering/update17/lab/balance.inc
docker exec -i "$lab" bash -seo pipefail <<'RUN'
umask 077
export APP_KEY=base64:$(openssl rand -base64 32)
export PATH=/usr/lib/postgresql/17/bin:$PATH
mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache
echo "APP_KEY=base64:$(openssl rand -base64 32)" >.env
runuser -u postgres -- initdb -D /tmp/pg --auth=trust --locale=C.UTF-8 >/dev/null
runuser -u postgres -- pg_ctl -D /tmp/pg -o "-k /tmp -c listen_addresses=127.0.0.1" -l /tmp/pg/log start
createdb -h 127.0.0.1 -U postgres nexvary_cx_test
php artisan migrate --force |tail -12
php artisan migrate:rollback --step=1 --force |tail -3
php artisan migrate --force|tail -3
GITHUB_ACTIONS=true php vendor/bin/pest tests/Feature/CreditWitnessTest.php --colors=never
export PGHOST=127.0.0.1 PGUSER=postgres
php recovery.php seed
test -s /tmp/receipt
pg_dump -Fc "$DB_DATABASE" > /tmp/copy.dump
tar -cf /tmp/audio.tar /tmp/capture.wav
mv /tmp/capture.wav /tmp/original
createdb restored_test
pg_restore --exit-on-error -d restored_test /tmp/copy.dump
tar -C / -xf /tmp/audio.tar
DB_DATABASE=restored_test php recovery.php verify | grep '^PASS 6 populated tables'
RUN
