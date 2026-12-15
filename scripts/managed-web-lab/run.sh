#!/bin/bash
# Launch only disposable network-disabled containers. Export committed CX sources only.
set -euo pipefail
umask 077
cd "$(git rev-parse --show-toplevel)"
test -f vendor/bin/pest
lab=scripts/managed-web-lab
tmp=$(mktemp -d)
web=
switch=
cleanup() {
    if [[ -n $switch ]]; then docker rm -f "$switch" >/dev/null || true; fi
    if [[ -n $web ]]; then docker rm -f "$web" >/dev/null || true; fi
    rm -rf -- "$tmp"
}
trap cleanup EXIT
fusion=53c822ddd8bd1b470ba3107e89503e6d08a9f91f
fs=ghcr.io/nexvary/nexvary-cx-freeswitch@sha256:68ea332636d6c6f5131cc23fb3db4408ff16ea5a92bfcb64feb1a1ea92b7dac8
echo "Testing $(git rev-parse HEAD) with FusionPBX $fusion"
curl -fsSL --retry 2 --max-time 180 "https://codeload.github.com/fusionpbx/fusionpbx/tar.gz/$fusion" -o "$tmp/source.tgz"
echo "642d15a68ae6f35e5e7e7f1096d14714bceec0738ef0fa6db794eb35c65a1fe1  $tmp/source.tgz" | sha256sum -c -
image=$(docker build -q "$lab")
web=$(docker run -d --network none -w /work -e CX_MANAGED_WEB_LAB=ephemeral -e APP_ENV=testing -e DB_CONNECTION=pgsql \
    -e DB_HOST=/tmp -e DB_PORT=55791 -e DB_USERNAME=postgres "$image" sleep 900)
docker exec "$web" mkdir -p /var/www/fusionpbx
docker exec -i "$web" tar -xz --strip-components=1 -C /var/www/fusionpbx < "$tmp/source.tgz"
git archive HEAD | docker exec -i "$web" tar -xf -
docker cp vendor "$web":/work/vendor
docker cp "$lab" "$web":/opt/lab
openssl rand -hex 32 | docker exec -i "$web" sh -c 'umask 077; cat > /tmp/esl'
docker exec "$web" bash /opt/lab/web.sh
docker exec -d "$web" php /opt/lab/listen.php
docker exec -d "$web" php -S 127.0.0.1:8851 /opt/lab/projection.php
docker exec -d "$web" sh /opt/lab/registrar.sh
switch=$(docker run -d -e CX_MANAGED_WEB_LAB=ephemeral --network "container:$web" --entrypoint sh "$fs" -c 'while ! test -f /tmp/start; do sleep 1; done; exec sh /tmp/switch.sh')
docker cp "$lab/switch.sh" "$switch":/tmp/switch.sh
docker exec "$web" cat /tmp/esl | docker exec -i "$switch" sh -c 'umask 077; cat > /tmp/esl; touch /tmp/start'
docker exec "$web" bash /opt/lab/test.sh
