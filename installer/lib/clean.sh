#!/usr/bin/env bash
# Clean installation admission for a verified native CX Cloud deployment.

nx_clean_plan() {
  local domain="$1" database="$2" candidate result switch_dir
  local -a known_files=(
    etc/systemd/system/nexvary-queue.service
    etc/systemd/system/nexvary-scheduler.service
    etc/systemd/system/nexvary-scheduler.timer
    etc/nginx/sites-enabled/nexvary-cx.conf
    etc/nginx/conf.d/nexvary-cx.conf
  )
  [[ "$database" =~ ^nexvary_cx_clean_[a-z0-9_]{1,30}$ ]] ||
    { nx_error 'Choose a new isolated database name starting with nexvary_cx_clean_.'; return 1; }

  printf 'deployment=%s\ninstalled_revision=%s\ntarget_domain=%s\nnew_database=%s\n' \
    "$NX_OP_LAYOUT" "$NX_OP_REVISION" "$domain" "$database"
  printf '%s\n' 'tls=preserve verified native TLS or generate a locally trusted certificate' \
    'preserve=old databases, PostgreSQL roles, Redis, recordings, backups, TLS keys' \
    'ports=80/tcp,443/tcp,5432/tcp,6379/tcp,8021/tcp,5060/tcp+udp,5061/tcp,5080/tcp+udp,16384-32768/udp'
  case "$NX_OP_LAYOUT" in
    native)
      [[ "$NX_OP_DOMAIN" == "$domain" ]] ||
        { nx_error 'The clean plan must retain the verified native domain.'; return 1; }
      # A dedicated switch and the conventional local Redis instance must already be live.
      nx_op_service freeswitch >&2 && nx_op_service redis-server >&2 ||
        { nx_error 'Review the existing switch and Redis services before replacement.'; return 1; }
      [[ -r /etc/redis/redis.conf ]] && grep -Eq '^requirepass [^[:space:]]+$' /etc/redis/redis.conf ||
        { nx_error 'The existing Redis layout requires a reviewed deployment procedure.'; return 1; }
      if [[ "$NX_OP_SCHEME" == https ]]; then
        nx_native_tls_directory "$domain" >/dev/null ||
          { nx_error 'The existing TLS configuration requires a reviewed deployment procedure.'; return 1; }
      fi
      [[ -f /etc/nexvary/freeswitch.conf && ! -L /etc/nexvary/freeswitch.conf &&
         -O /etc/nexvary/freeswitch.conf ]] ||
        { nx_error 'FreeSWITCH ownership is not established by the managed installation.'; return 1; }
      switch_dir=$(nx_upgrade_freeswitch_configuration) || return 1
      for candidate in directory dialplan sip_profiles; do
        [[ -d "$switch_dir/$candidate" && ! -L "$switch_dir/$candidate" ]] || return 1
      done
      # A new DB cannot safely adopt existing SIP registrations/dialplans.
      # Pending switch-specific retirements must be reviewed with the old PBX data intact.
      result=0
      grep -rqE --include='*.xml' 'nexvary[-_](extension_id|tenant|outbound|blacklist)|sip_h_Privacy' \
        "$switch_dir/directory" "$switch_dir/dialplan" "$switch_dir/sip_profiles" || result=$?
      if [[ "$result" != 1 ]]; then
        nx_error 'Existing managed SIP routing requires a switch-specific retirement plan before starting a fresh database.'
        return 1
      fi
      nx_uninstall '' /var/www/nexvary-cx /var/lib/nexvary-uninstall plan || return 1
      printf '%s\n' 'quarantine=/var/www/nexvary-cx,/etc/nexvary/installed_revision'
      for candidate in "${known_files[@]}"; do
        if [[ -L "/$candidate" ]]; then
          printf '%s %s\n' "$candidate" "$(readlink -- "/$candidate")"
        elif [[ -f "/$candidate" ]]; then
          sha256sum -- "/$candidate"
        fi
      done ;;
    fresh)
      # This path admits fresh hosts with no active, unattributed telephony deployment.
      if [[ -e /etc/freeswitch/freeswitch.xml || -e /usr/local/freeswitch/conf/freeswitch.xml ]]; then
        nx_error 'An unattributed FreeSWITCH instance requires operator review.'
        return 1
      fi ;;
    *) nx_error 'Use the read-only legacy inventory and a reviewed migration plan for this deployment.'; return 1 ;;
  esac

  if command -v pg_isready >/dev/null && pg_isready -q; then
    result=$(sudo -u postgres psql --no-psqlrc -At -d postgres -v ON_ERROR_STOP=1 \
      -c "SELECT 1 FROM pg_catalog.pg_database WHERE datname='$database' UNION ALL SELECT 1 FROM pg_catalog.pg_roles WHERE rolname='$database'") ||
      { nx_error 'Could not verify that the planned database and role are unused.'; return 1; }
    [[ -z "$result" ]] || { nx_error 'The planned database or role already exists.'; return 1; }
  elif [[ "$NX_OP_LAYOUT" == native ]]; then
    nx_error 'The existing PostgreSQL service must be reachable for a clean plan.'
    return 1
  fi
}

nx_clean_archive_native() {
  local recovery_key="$1" backup_dir="$2" tools_dir="$3" report protected
  report=$(bash "$tools_dir/nexvary-backup.sh" "$recovery_key" "$backup_dir") || return 1
  printf '%s\n' "$report" >&2
  protected="${report##*Encrypted recovery export written to }"
  [[ "$protected" == "$backup_dir"/nexvary-backup-* && -d "$protected" && ! -L "$protected" ]] &&
    (cd -- "$protected" && sha256sum --check --strict --quiet SHA256SUMS) || return 1

  local quarantine_dir=/var/www/.nexvary-cx-quarantine quarantine
  [[ ! -L "$quarantine_dir" ]] || return 1
  install -d -m 0700 "$quarantine_dir" || return 1
  [[ -O "$quarantine_dir" && "$(stat -c %a "$quarantine_dir")" == 700 &&
    "$(stat -c %d "$quarantine_dir")" == "$(stat -c %d /var/www/nexvary-cx)" ]] || return 1
  quarantine=$(mktemp -d "$quarantine_dir/detached.XXXXXX") || return 1
  printf '%s\n' "$protected" > "$quarantine/protected-backup"
  nx_uninstall '' /var/www/nexvary-cx /var/lib/nexvary-uninstall apply > "$quarantine/detached-services" || return 1
  cat "$quarantine/detached-services" >&2
  printf 'quarantine=%s\n' "$quarantine" >&2
  mv -T -- /etc/nexvary/installed_revision "$quarantine/installed_revision" || return 1
  if ! mv -T -- /var/www/nexvary-cx "$quarantine/application"; then
    mv -T -- "$quarantine/installed_revision" /etc/nexvary/installed_revision
    return 1
  fi
}
