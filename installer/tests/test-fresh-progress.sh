#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/../lib/ui.sh"
source "$(dirname "$0")/../lib/fresh.sh"
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
export NX_FRESH_DIR=$tmp NX_FRESH_ID=fixture NX_DOMAIN=lab.example.test NX_HTTPS=certbot
NX_CERTBOT_EMAIL=never-print@example.test
export NX_CERTBOT_EMAIL
systemctl() { echo running; }
nx_fs_memory_kib() { echo 1048576; }
getent() { return 2; }
nx_fresh_summary > "$tmp/summary"
for token in 'vCPUs=' effective_RAM_KiB=1048576 required_KiB=20971520 local_resolution=unresolved 'inbound TCP 80' profile=strict; do
  grep -Fq "$token" "$tmp/summary"
done
! grep -q never-print "$tmp/summary" || exit 1
nx_fresh_write_progress 1
nx_fresh_phase 1 dependencies true > "$tmp/out"
grep -q 'progress=0% .*ETA=unavailable' "$tmp/out"
grep -q 'progress=14% .*elapsed_seconds=' "$tmp/out"
nx_fresh_phase 1 dependencies false > "$tmp/skipped"
grep -q previously_completed "$tmp/skipped"
set +e
(set -e; nx_fresh_phase 2 postgresql false) > "$tmp/failed"
result=$?
set -e
[[ "$result" != 0 && "$(< "$tmp/progress")" == 'fixture 2' ]]
if grep -q 'result=completed' "$tmp/failed"; then exit 1; fi
for step in {2..7}; do nx_fresh_phase "$step" "step$step" true; done > "$tmp/rest"
grep -q 'progress=100% (7/7 stages)' "$tmp/rest"
(
  nproc() { echo 2; }
  nx_fs_memory_kib() { echo 2021532; }
  export NX_OS_CODENAME=trixie NX_HTTPS=existing-cert NX_FRESH_PROFILE=debian-base NX_FRESH_PCRE2=''
  [[ "$(nx_fresh_eta 1)" == '~40s '* && "$(nx_fresh_eta 3)" == '~20s '* ]]
  NX_OS_CODENAME=bookworm
  [[ "$(nx_fresh_eta 2)" == '~30s '* ]]
  unset NX_FRESH_PROFILE
  if nx_fresh_eta 1; then exit 1; fi
  NX_FRESH_PCRE2=10.49
  [[ "$(nx_fresh_eta 1)" == '~50s '* ]]
  NX_OS_CODENAME=trixie
  [[ "$(nx_fresh_eta 1)" == '~60s '* ]]
  if nx_fresh_eta 7 || NX_HTTPS=certbot nx_fresh_eta 1; then exit 1; fi
  nx_fs_memory_kib() { echo 1048576; }
  if nx_fresh_eta 1; then exit 1; fi
)
echo 'PASS resource summary, failed phase, resume and completed-stage progress'
