#!/bin/sh
set -eu
umask 077
cd "$(dirname "$0")/../.."
test "$(uname -m)" = x86_64
for x in docker cc openssl python3; do command -v "$x" >/dev/null; done
case "$(docker context inspect --format '{{.Endpoints.docker.Host}}')" in unix://*) ;; *) exit 1;; esac
test -z "${DOCKER_HOST:-}"
test "$(docker info --format '{{.NCPU}}')" -ge 2
test "$(docker info --format '{{.MemTotal}}')" -ge 2147483648
run=$(mktemp -d "$PWD/pilot.XXXXXXXX")
echo "Evidence $run"
mkdir "$run/root"
docker run --rm -v "$run/root:/out" debian:bookworm-slim sh -ec '
  apt-get update -qq
  apt-get install -y --no-install-recommends sip-tester
  cp --parents /usr/bin/sipp /out
  ldd /usr/bin/sipp | awk "/=> \\// {print \$3}" | while read -r lib; do
    case "$lib" in */libc.so.*|*/libm.so.*|*/libpthread.so.*) continue;; esac
    cp -L --parents "$lib" /out
  done'
sha256sum scripts/qa-session-rate/* resources/pbx/outbound-admission.lua > "$run/inputs.sha256"
sh scripts/qa-session-rate/launch.sh "$run/root" pilot > "$run/pilot.txt"
python3 -B tools/rc2-lab/review.py "$run/pilot.txt" > "$run/summary.json"
cat "$run/summary.json"
