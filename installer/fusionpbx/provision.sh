#!/usr/bin/env bash
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin

test "$EUID" -eq 0
[[ "$#" -eq 1 || ( "$#" -eq 2 && "$2" == --call-runtime ) ]]
switch_group="$1"
[[ "$switch_group" =~ ^[a-z_][a-z0-9_-]*$ ]] && getent group "$switch_group" >/dev/null
source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
vendor_dir=/usr/share/freeswitch/scripts/app/xml_handler/resources/scripts/configuration
upstream=55c4957cecada90801d0fdc020f1ea76889ff159f8df5951f4e91b0a18b02bde
installed=/usr/local/lib/nexvary/fusionpbx
key=/etc/nexvary/fusionpbx-sofia.key
pub=/etc/nexvary/fusionpbx-sofia.pub
test -x /usr/bin/php8.3
test -f /etc/nexvary/fusionpbx-domains.json && test ! -L /etc/nexvary/fusionpbx-domains.json
test "$(sha256sum /var/www/fusionpbx/app/gateways/app_config.php | cut -d' ' -f1)" = 340b730886925e2a102e7e0d166c17c76afb008a545abcdef36aa0f4c525706c
test ! -L "$vendor_dir/sofia.conf.lua" && test ! -L "$vendor_dir/sofia.vendor.lua"
if [[ -f "$vendor_dir/sofia.vendor.lua" ]]; then
  test "$(sha256sum "$vendor_dir/sofia.vendor.lua" | cut -d' ' -f1)" = "$upstream"
  cmp -s "$vendor_dir/sofia.conf.lua" "$source_dir/sofia.conf.lua"
else
  test "$(sha256sum "$vendor_dir/sofia.conf.lua" | cut -d' ' -f1)" = "$upstream"
  install -m 0644 "$vendor_dir/sofia.conf.lua" "$vendor_dir/sofia.vendor.lua"
fi
install -d -m 0755 "$installed"
if [[ ! -e "$key" && ! -e "$pub" && ! -L "$key" && ! -L "$pub" ]]; then
  /usr/bin/php8.3 -r '
    $pair = sodium_crypto_box_keypair();
    if (file_put_contents($argv[1], base64_encode($pair)."\n") === false ||
        file_put_contents($argv[2], base64_encode(sodium_crypto_box_publickey($pair))."\n") === false) exit(1);
  ' "$key" "$pub"
  chgrp "$switch_group" "$key"
  chmod 0640 "$key"
  chmod 0644 "$pub"
fi
test -f "$key" && test ! -L "$key" && test -f "$pub" && test ! -L "$pub"
for file in GatewayWriter.php InboundRouteWriter.php SofiaCredentialEnvelope.php gateway-broker.php sofia-credential.php sofia.conf.lua outbound.lua; do
  install -m 0644 "$source_dir/$file" "$installed/$file"
done
replacement="$(mktemp "$vendor_dir/.sofia.conf.XXXXXXXX")"
trap 'rm -f -- "$replacement"' EXIT
install -m 0644 "$source_dir/sofia.conf.lua" "$replacement"
mv -fT -- "$replacement" "$vendor_dir/sofia.conf.lua"
for unit in nexvary-cx-fusionpbx.socket nexvary-cx-fusionpbx@.service; do
  install -m 0644 "$source_dir/../managed-services/$unit" "/etc/systemd/system/$unit"
done
systemctl daemon-reload
systemctl enable --now nexvary-cx-fusionpbx.socket
if [[ "${2:-}" == --call-runtime ]]; then
  bash "$source_dir/../provision-managed-services.sh" notifications
  python3 -I "$source_dir/provision-runtime.py" "$switch_group"
fi
