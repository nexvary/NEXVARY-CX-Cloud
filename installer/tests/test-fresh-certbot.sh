#!/bin/bash
set -euo pipefail
lib=$(cd "$(dirname "$0")/../lib" && pwd)
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
source "$lib/ui.sh"
source "$lib/fresh.sh"
# Only substitute the fixture directory in the function under test.
mkdir -p "$tmp/www/html"
source <(declare -f nx_fresh_issue_certbot | sed "s|/var/www|$tmp/www|g")
NX_DOMAIN=pbx.nexvary.test
NX_CERTBOT_EMAIL=qa@example.test
systemctl() { echo "$*" >> "$tmp/services"; [[ "$*" == 'is-active --quiet nginx' && "${inactive:-}" != 1 ]]; }
certbot() { printf '%s\n' "$@" >> "$tmp/options"; echo private-acme-output; return "${status:-0}"; }
reject() {
  if (nx_fresh_issue_certbot) > "$tmp/error" 2>&1; then exit 1; fi
  if grep -qF private-acme-output "$tmp/error"; then exit 1; fi
}
nx_fresh_issue_certbot
grep -qxF -- '--webroot' "$tmp/options"
grep -qxF -- "$tmp/www/html" "$tmp/options"
grep -qxF -- '--deploy-hook' "$tmp/options"
grep -qxF '/usr/sbin/nginx -t && /usr/bin/systemctl reload nginx' "$tmp/options"
status=1 reject
grep -q 'Certbot failed' "$tmp/error"
if grep -vFx 'is-active --quiet nginx' "$tmp/services"; then exit 1; fi
: > "$tmp/options"
inactive=1 reject
mkdir "$tmp/www/html/.well-known"
ln -s "$tmp/absent" "$tmp/www/html/.well-known/acme-challenge"
reject
unlink "$tmp/www/html/.well-known/acme-challenge"
chmod 0777 "$tmp/www/html/.well-known"
reject
[[ ! -s "$tmp/options" ]]
echo 'PASS Certbot webroot, reload hook, no Nginx stop, challenge failure and unsafe paths'
