#!/bin/bash
# Build dependencies first. Both disposable services then share only loopback and synthetic media.
set -euo pipefail
umask 077
cd "$(git rev-parse --show-toplevel)"
test -f vendor/bin/pest
lab=scripts/voicemail-lab
case "${CX_VM_TEST_CAP:-}" in ''|5|8|10|15|30|60|120) ;; *) exit 1 ;; esac
export CX_VM_TEST_CAP="${CX_VM_TEST_CAP:-}"
fs=nexvary-vm:$(git rev-parse HEAD)
if ! docker image inspect "$fs" >/dev/null 2>&1; then
    docker build -q -t "$fs" docker/freeswitch
fi
image=$(docker build -q scripts/managed-web-lab)
web=
switch=
media=$(docker volume create)
cleanup() {
    if [[ -n $switch ]]; then docker rm -f "$switch" >/dev/null || true; fi
    if [[ -n $web ]]; then docker rm -f "$web" >/dev/null || true; fi
    docker volume rm "$media" >/dev/null
}
trap cleanup EXIT
root=/usr/local/var/lib/freeswitch/storage
web=$(docker run -d --network none -v "$media:$root" -w /work -e CX_VM_SHORT -e CX_VM_TEST_CAP -e CX_VM_LAB=ephemeral -e APP_ENV=testing \
    -e DB_CONNECTION=pgsql -e DB_HOST=/tmp -e DB_PORT=55791 -e DB_USERNAME=postgres -e DB_DATABASE=cx_vm_test \
    -e FREESWITCH_VOICEMAIL_DIR="$root/voicemail/default" "$image" sleep 300)
git archive HEAD | docker exec -i "$web" tar -xf -
docker cp vendor "$web":/work/vendor
docker cp "$lab/NativeVoicemailTest.php" "$web":/work/tests/Feature/NativeVoicemailTest.php
docker cp tests/fixtures/voicemail_smtp.py "$web":/work/tests/fixtures/voicemail_smtp.py
openssl rand -hex 32 | docker exec -i "$web" sh -c 'umask 077; cat > /tmp/esl'
switch=$(docker run -d -e CX_VM_TEST_CAP -e CX_VM_LAB=ephemeral --network "container:$web" -v "$media:$root" --entrypoint sh "$fs" \
    -c 'while ! test -f /tmp/start; do sleep 1; done; exec sh /tmp/switch.sh')
docker cp "$lab/switch.sh" "$switch":/tmp/switch.sh
docker exec "$web" cat /tmp/esl | docker exec -i "$switch" sh -c 'umask 077; cat > /tmp/esl; touch /tmp/start'
docker exec -i "$web" bash -seu < "$lab/test.sh"
