#!/bin/bash
# Authenticate and enable the restricted Native operations socket only.
# Never fetch or apply the app, alter fax settings or request private keys.
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
[[ $# == 1 && ( $1 == --verify-only || $1 == --enable ) ]] || exit 64
if [[ $1 == --enable && $EUID != 0 ]]; then echo 'Root required to enable the socket.' >&2; exit 1; fi
base=https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/cx-native-engineering-3a35fd1
dir=$(mktemp -d /tmp/cx-panel.XXXXXXXX)
trap 'rm -rf -- "$dir"' EXIT
cd "$dir"
for item in panel-runner.tar.gz panel-runner.sig; do
  curl --disable -fsSL --proto '=https' --proto-redir '=https' --connect-timeout 10 --max-time 90 \
    --max-filesize 65536 --retry 2 "$base/$item" -o "$item"
done
echo 'b8dc73a48e6cf0e3116fc8916eae508501e0897b824956ef3d4aa7f89b9022ea  panel-runner.tar.gz' | sha256sum --check --strict
tar xzf panel-runner.tar.gz --no-same-owner --no-same-permissions
openssl pkey -pubin -in panel-runner/publisher.pem -outform DER -out publisher.der
echo 'f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299  publisher.der' | sha256sum --check --strict
openssl dgst -sha256 -verify panel-runner/publisher.pem -signature panel-runner.sig panel-runner.tar.gz
(cd panel-runner; sha256sum --check --strict --quiet SHA256SUMS)
if [[ $1 == --enable ]]; then
  bash panel-runner/bootstrap.sh
  systemctl is-active nexvary-cx-operations.socket
fi
