#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/../.."
source installer/lib/panel-fax.sh
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
printf '0 upgraded, 24 newly installed, 0 to remove and 19 not upgraded.\n' > "$tmp/plan"
nx_panel_fax_plan "$tmp/plan"
for change in 'Remv postgres' 'Purg redis' 'Inst libc6 [1] (2 Debian)' ; do
  printf '%s\n' "$change" >> "$tmp/plan"
  if nx_panel_fax_plan "$tmp/plan"; then exit 1; fi
  sed -i '$d' "$tmp/plan"
done
printf 'APP_ENV=production\n' > "$tmp/env"
nx_panel_fax_env "$tmp/env"
grep -Fxq 'NEXVARY_FAX_EXTERNAL_ENABLED=false' "$tmp/env"
if nx_panel_fax_env "$tmp/env"; then exit 1; fi
printf '# NEXVARY CX Cloud — Nginx HTTPS configuration\n    root /var/www/nexvary-cx/public;\n' > "$tmp/site"
printf '[nexvary-cx]\n' > "$tmp/pool"
nx_panel_fax_limits "$tmp/site" "$tmp/pool"
nx_panel_fax_limits "$tmp/site" "$tmp/pool"
grep -Fxq '    client_max_body_size 5m;' "$tmp/site"
grep -Fxq 'php_admin_value[upload_max_filesize] = 4M' "$tmp/pool"
echo '[other]' >> "$tmp/pool"
if nx_panel_fax_limits "$tmp/site" "$tmp/pool"; then exit 1; fi
echo 'PASS additive APT plan, explicit fax configuration and scoped upload limits'
