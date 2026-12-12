#!/bin/bash
# Run once as root from an independently authenticated distribution.
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
[[ $EUID == 0 && $# == 1 && "$1" =~ ^[a-f0-9]{64}$ ]]
base=$(cd -- "$(dirname -- "$0")" && pwd -P)
source "$base/lib/operations.sh"
nx_op_probe /
[[ "$NX_OP_LAYOUT" == native && "$NX_OP_SCHEME" == https ]]
[[ ! -e /etc/systemd/system/nexvary-cx-managed.service && ! -e /srv/nexvary-cx-managed ]]
key=/etc/nexvary/update-publisher.pem
for path in /etc/nexvary "$key" /usr/local /usr/local/lib; do
  [[ ! -L "$path" && $(stat -c %u "$path") == 0 ]]
  (( (8#$(stat -c %a "$path") & 8#022) == 0 ))
done
[[ -f "$key" ]]
fingerprint=$(openssl pkey -pubin -in "$key" -outform DER | sha256sum)
[[ "${fingerprint%% *}" == "$1" ]]
getent passwd nexvary >/dev/null
getent group nexvary >/dev/null
bin=/usr/local/lib/nexvary-panel
units=/etc/systemd/system
[[ ! -L "$bin" ]]
if [[ -e "$bin" ]]; then [[ $(stat -c '%u:%a' "$bin") == 0:755 ]]; fi
install -d -m 0755 "$bin"
install -m 0644 "$base/managed-operations.py" "$base/../UPDATE-NEXVARY.sh" "$bin/"
for unit in nexvary-cx-operations.socket nexvary-cx-operations@.service; do
  [[ ! -L "$units/$unit" ]]
  if [[ -e "$units/$unit" ]]; then grep -qx '# NEXVARY native panel' "$units/$unit"; fi
  {
    echo '# NEXVARY native panel'
    sed -e 's/^SocketGroup=nexvary-cx-managed$/SocketGroup=nexvary/' \
        -e 's|/usr/local/lib/nexvary/managed-operations.py$|/usr/local/lib/nexvary-panel/managed-operations.py --native|' \
        "$base/managed-services/$unit"
  } > "$bin/$unit"
  install -m 0644 "$bin/$unit" "$units/$unit"
done
systemctl daemon-reload
systemctl enable --now nexvary-cx-operations.socket
test -S /run/nexvary-cx-operations/control.sock
