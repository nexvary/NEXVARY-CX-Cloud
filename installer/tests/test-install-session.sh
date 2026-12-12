#!/bin/bash
# Run only in a disposable Debian systemd VM. This simulates work, not a full installation.
set -euo pipefail
umask 077
[[ "$EUID" == 0 && "${NX_DISPOSABLE_DEBIAN_GUEST:-}" == yes &&
   "$(ps -p 1 -o comm=)" == systemd && ! -e /var/lib/nexvary-installer &&
   ! -e /run/nexvary/fresh && ! -e /etc/nexvary ]]
repo=$(cd "$(dirname "$0")/../.." && pwd)
fixture=$(mktemp -d)
state=/run/nexvary/fresh
data=/var/lib/nexvary-installer
install -d -m 0750 /run/nexvary
mkdir -m 0700 "$data"
cp -a "$repo/installer" "$fixture/"
cat > "$fixture/client" <<'CLIENT'
set -euo pipefail
cd "$(dirname "$0")"
source installer/lib/ui.sh
source installer/lib/fresh.sh
source installer/lib/install-session.sh
nx_install_attach "$PWD" revision --fresh-only "--domain=$1" --https=self --profile=debian-base
CLIENT
cat > "$fixture/INSTALL-NEXVARY.sh" <<'WORK'
set -euo pipefail
cd "$(dirname "$0")"
source installer/lib/install-session.sh
nx_install_worker
[[ "$*" == '--fresh-only --domain=lab.example.test --https=self --profile=debian-base' ]]
echo launch >> launches
if [[ ! -f completed ]]; then
  if [[ ! -e retry ]]; then touch retry; echo 'Injected stage error'; exit 23; fi
  echo 'Waiting for disconnect'
  for attempt in {1..120}; do
    [[ ! -e proceed ]] || break
    sleep 1
  done
  [[ -f proceed ]]
  openssl rand -hex 32 > /var/lib/nexvary-installer/owner-password.pending
  touch completed
fi
echo 'Checks succeeded'
WORK
client() {
  env -u CI script -qec "bash $fixture/client $1" /dev/null
}
if client lab.example.test > "$fixture/error"; then exit 1; fi
grep -q 'Injected stage error' "$fixture/error"
echo 'PASS failed service never delivers a credential'
# Drop the entire pseudo-terminal while work is in progress.
env -u CI timeout 16 script -qec "bash $fixture/client lab.example.test" /dev/null > "$fixture/attached" 2>&1 &
terminal=$!
for _ in {1..25}; do
  if grep -q 'Waiting for disconnect' "$state/output"; then break; fi
  sleep 0.5
done
grep -q 'Waiting for disconnect' "$state/output"
if client lab.example.test > "$fixture/concurrent"; then exit 1; fi
grep -q 'already attached' "$fixture/concurrent"
wait "$terminal" || [[ "$?" == 124 ]]
systemctl is-active --quiet nexvary-fresh.service
echo 'PASS detached worker survives terminal closure and rejects a concurrent client'
if client other.example.test > "$fixture/other"; then exit 1; fi
grep -q 'different release or options' "$fixture/other"
(sleep 5; touch "$fixture/proceed") &
client lab.example.test | awk '
  /Reconnected/ {reconnected++}
  /Initial owner login: nexvary[.]com/ {login++}
  /Initial owner password:/ {if (length($4) >= 64) password++}
  END {exit !(reconnected == 1 && login == 1 && password == 1)}'
[[ ! -e "$data/owner-password.pending" && "$(wc -l < "$fixture/launches")" == 2 ]]
if grep -Eq 'Initial owner|[a-f0-9]{64}' "$state/output"; then exit 1; fi
if journalctl --no-pager -u nexvary-fresh.service | grep -E 'Initial owner|[a-f0-9]{64}' >/dev/null; then exit 1; fi
client lab.example.test | awk '/Initial owner/ {bad++} /Checks succeeded/ {ok++} END {exit (bad || !ok)}'
echo 'PASS same-request reconnect, terminal-only delivery once, no replay or journal disclosure'
rmdir "$data"
rm -rf -- "$fixture" "$state"
