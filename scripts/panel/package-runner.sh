#!/bin/bash
set -euo pipefail
[[ $# == 3 && $2 =~ ^[0-9a-f]{64}$ && $3 =~ ^[0-9a-f]{40}$ ]]
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
dir="$work/panel-runner"
mkdir -p "$dir/installer/"{lib,managed-services}
cp installer/{managed-operations.py,provision-native-updates.sh} "$dir/installer/"
cp installer/lib/operations.sh "$dir/installer/lib/"
cp installer/managed-services/nexvary-cx-operations{.socket,@.service} "$dir/installer/managed-services/"
cp UPDATE-NEXVARY.sh scripts/panel/bootstrap.sh "$dir/"
cp "$1" "$dir/publisher.pem"
digest=$(openssl pkey -pubin -in "$dir/publisher.pem" -outform DER | sha256sum)
[[ ${digest%% *} == "$2" ]]
printf '%s\n' "$2" > "$dir/PUBLISHER"
printf '%s\n' "$3" > "$dir/FROM"
echo development > "$dir/CHANNEL"
(cd "$dir"; find . -type f ! -name SHA256SUMS -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS)
tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -czf panel-runner.tar.gz -C "$work" panel-runner
