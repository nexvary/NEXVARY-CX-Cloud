#!/bin/bash
# Offline, one-time setup for the first native panel upgrade. Verify the
# published bootstrap SHA-256 independently before running as root.
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
[[ $EUID == 0 && $# == 0 ]]
base=$(cd -- "$(dirname -- "$0")" && pwd -P)
cd "$base"
sha256sum --check --strict --quiet SHA256SUMS
source installer/lib/operations.sh
nx_op_probe /
[[ $NX_OP_LAYOUT == native && $NX_OP_SCHEME == https && $NX_OP_REVISION == "$(<FROM)" ]]
[[ ! -e /etc/nexvary/panel-pending && ! -L /etc/nexvary/panel-pending ]]
[[ ! -e /etc/nexvary/update-sequence && ! -L /etc/nexvary/update-sequence ]]
[[ ! -L /etc/nexvary && $(stat -c %u /etc/nexvary) == 0 ]]
(( (8#$(stat -c %a /etc/nexvary) & 8#022) == 0 ))
pin=$(<PUBLISHER)
key=/etc/nexvary/update-publisher.pem
channel=/etc/nexvary/panel-channel
[[ $pin =~ ^[0-9a-f]{64}$ && ! -L "$key" && ! -L "$channel" ]]
fingerprint=$(openssl pkey -pubin -in publisher.pem -outform DER | sha256sum)
[[ ${fingerprint%% *} == "$pin" ]]
if [[ -e "$key" ]]; then
  [[ -f "$key" ]] && cmp -s publisher.pem "$key" || exit 1
fi
if [[ -e "$channel" ]]; then
  [[ -f "$channel" && $(<"$channel") == development && $(stat -c %u:%a "$channel") == 0:644 ]]
fi
if [[ ! -e "$key" ]]; then install -m 0644 publisher.pem "$key"; fi
if [[ ! -e "$channel" ]]; then install -m 0644 CHANNEL "$channel"; fi
bash installer/provision-native-updates.sh "$pin"
echo 'Panel runner enabled. No application or telephony update was applied.'
