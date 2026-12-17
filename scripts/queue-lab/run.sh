#!/bin/bash
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
test -f vendor/bin/pest
lab=scripts/queue-lab
image=$(docker build -q scripts/managed-web-lab)
fs=ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8
volume=$(docker volume create)
web=
switch=
cleanup() {
    if [[ -n $switch ]]; then docker rm -f "$switch" >/dev/null; fi
    if [[ -n $web ]]; then docker rm -f "$web" >/dev/null; fi
    docker volume rm "$volume" >/dev/null
}
trap cleanup EXIT
web=$(docker run -d --network none -w /work -v "$volume":/tmp/fs -e APP_ENV=testing -e DB_CONNECTION=pgsql \
    -e DB_HOST=/tmp -e DB_PORT=55791 -e DB_DATABASE=queue_lab -e DB_USERNAME=postgres -e CACHE_STORE=array \
    -e FREESWITCH_MANAGE_TENANT_XML=true -e FREESWITCH_CONF_DIR=/tmp/fs "$image" sleep 1200)
revision=$(git rev-parse HEAD)
echo "Queue lab on $revision"
git archive "$revision" | docker exec -i "$web" tar -xf -
docker cp vendor "$web":/work/vendor
docker cp "$lab" "$web":/opt/lab
docker exec "$web" bash /opt/lab/db.sh
switch=$(docker run -d --network "container:$web" -v "$volume":/tmp/fs -e CX_MANAGED_WEB_LAB=ephemeral --entrypoint sh "$fs" -c 'while ! test -f /tmp/start; do sleep 1; done; exec sh /tmp/switch.sh')
docker cp "$lab/switch.sh" "$switch":/tmp/switch.sh
docker exec "$web" cat /tmp/esl | docker exec -i "$switch" sh -c 'umask 077; cat > /tmp/esl; touch /tmp/start'
if [[ ${1:-} == contact-center ]]; then
    for count in 2 5 10; do docker exec "$web" php /opt/lab/probe.php "$count"; done
else
    docker exec "$web" php /opt/lab/probe.php
fi
