#!/usr/bin/env bash
# Opt-in for one signed native target, never inferred from an HTTP request.
nx_panel_fax_plan() {
  local plan=$1
  grep -Eq '^0 upgraded, [0-9]+ newly installed, 0 to remove and [0-9]+ not upgraded\.$' "$plan" &&
    ! grep -Eq '^(Remv|Purg|Inst [^ ]+ \[)' "$plan"
}

nx_panel_fax_limits() {
  local site=$1 pool=$2
  grep -q '^# NEXVARY CX Cloud .* Nginx HTTPS configuration$' "$site" &&
    [[ $(grep -c '^    root /var/www/nexvary-cx/public;$' "$site") == 1 ]] &&
    [[ $(grep -c '^\[' "$pool") == 1 ]] && grep -Fxq '[nexvary-cx]' "$pool" || return 1
  if grep -q 'client_max_body_size' "$site"; then
    [[ $(grep -c client_max_body_size "$site") == 1 ]] && grep -Fxq '    client_max_body_size 5m;' "$site" || return 1
  else
    sed -i '\|^    root /var/www/nexvary-cx/public;$|a\    client_max_body_size 5m;' "$site" || return 1
  fi
  if grep -Eq 'post_max_size|upload_max_filesize' "$pool"; then
    [[ $(grep -Ec 'post_max_size|upload_max_filesize' "$pool") == 2 ]] &&
      grep -Fxq 'php_admin_value[upload_max_filesize] = 4M' "$pool" &&
      grep -Fxq 'php_admin_value[post_max_size] = 5M' "$pool" || return 1
  else
    printf '\nphp_admin_value[upload_max_filesize] = 4M\nphp_admin_value[post_max_size] = 5M\n' >> "$pool"
  fi
}

nx_panel_fax_env() {
  local file=$1
  # Do not replace custom settings, opt-outs or an approved external route.
  if grep -Eq '^[[:space:]]*(export[[:space:]]+)?(FREESWITCH_FAX_|NEXVARY_FAX_)' "$file"; then
    return 1
  fi
  cat >> "$file" <<'FAX'

FREESWITCH_FAX_DIR=/var/lib/nexvary-fax
NEXVARY_FAX_PDF_BINARY=/usr/bin/tiff2pdf
NEXVARY_FAX_PDF_RENDERER=/usr/bin/gs
NEXVARY_FAX_OUTBOX_ENABLED=true
NEXVARY_FAX_EMAIL_ENABLED=true
NEXVARY_FAX_EXTERNAL_ENABLED=false
FAX
}

nx_panel_fax_prepare() (
  set -euo pipefail
  export LC_ALL=C DEBIAN_FRONTEND=noninteractive
  local stage=$1 file user spool=/var/lib/nexvary-fax
  local -a apt=(apt-get --no-remove --no-upgrade --no-install-recommends)
  local -a packages=(acl ghostscript libtiff-tools)
  echo 'panel_fax_platform=running'
  [[ $(dpkg --print-architecture) == amd64 && $(cat /etc/debian_version) =~ ^1[23]\. ]]
  for user in freeswitch nexvary; do id -Gn "$user" | grep -qw nexvary-pbx; done
  echo 'panel_fax_spandsp=running'
  nx_op_sofia fax
  echo 'panel_fax_site=running'
  for file in "$fax_site" "$fax_pool"; do
    [[ -f "$file" && ! -L "$file" && $(stat -c '%u:%a:%h' "$file") == 0:644:1 ]]
  done
  cp "$fax_site" "$stage/site.before"
  cp "$fax_pool" "$stage/pool.before"
  cp "$fax_site" "$stage/site.after"
  cp "$fax_pool" "$stage/pool.after"
  echo 'panel_fax_limits=running'
  nx_panel_fax_limits "$stage/site.after" "$stage/pool.after"
  echo 'panel_fax_settings=running'
  nx_panel_fax_env "$stage/next/.env"
  echo 'panel_fax_spool=running'
  if [[ -e "$spool" || -L "$spool" ]]; then
    [[ -d "$spool" && ! -L "$spool" && $(stat -c '%U:%G:%a' "$spool") == root:nexvary-pbx:2770 ]]
  fi
  if [[ ! -x /usr/bin/gs || ! -x /usr/bin/tiff2pdf || ! -x /usr/bin/setfacl ]]; then
    echo 'panel_fax_plan=running'
    "${apt[@]}" -s install "${packages[@]}" > "$stage/fax-plan"
    nx_panel_fax_plan "$stage/fax-plan"
    echo 'panel_fax_download=running'
    "${apt[@]}" -y --download-only install "${packages[@]}"
    "${apt[@]}" -s install "${packages[@]}" | cmp - "$stage/fax-plan"
    echo 'panel_fax_install=running'
    "${apt[@]}" --no-download -y install "${packages[@]}"
  fi
  [[ -x /usr/bin/gs && -x /usr/bin/tiff2pdf ]]
  if [[ ! -d "$spool" ]]; then
    install -d -o root -g nexvary-pbx -m 2770 "$spool"
    setfacl -m d:u::rwx,d:g::rwx,d:o::--- "$spool"
  fi
  echo 'panel_fax_permissions=running'
  getfacl -cp "$spool" | grep -Fxq 'default:group::rwx'
  getfacl -cp "$spool" | grep -Fxq 'default:other::---'
  if getfacl -cp "$spool" | grep -Eq '^(default:)?(user|group):[^:]+:'; then exit 1; fi
  for user in freeswitch nexvary; do runuser -u "$user" -- test -w "$spool"; done
  echo panel_fax_prepared=ok
)

nx_panel_fax_switch() {
  local stage=$1 version=$2
  if [[ $version == after ]]; then
    cmp -s "$fax_site" "$stage/site.before"
    cmp -s "$fax_pool" "$stage/pool.before"
    touch "$stage/revert-limits"
  fi
  install -o root -g root -m 0644 "$stage/site.$version" "$fax_site"
  install -o root -g root -m 0644 "$stage/pool.$version" "$fax_pool"
  nginx -t
  php-fpm8.3 -t
  systemctl reload nginx
}
