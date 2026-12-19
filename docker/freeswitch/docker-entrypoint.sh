#!/usr/bin/env bash
# FreeSWITCH Docker entrypoint
# Initialises /etc/freeswitch from the image defaults on first run,
# injects secrets, then execs FreeSWITCH in the foreground.
set -euo pipefail

FS_CONF="${FREESWITCH_CONF_DIR:-/etc/freeswitch}"
FS_LOG="${FREESWITCH_LOG_DIR:-/var/log/freeswitch}"
FS_DATA='/var/lib/freeswitch'
FS_DEFAULT_CONF='/usr/share/nexvary/freeswitch-defaults'
FS_OVERRIDE_CONF='/usr/share/nexvary/freeswitch-overrides'

prepare_managed_callcenter() (
  local autoload="$1/autoload_configs" catalog managed section staged
  catalog="$autoload/callcenter.conf.xml"
  managed="$autoload/nexvary-callcenter"
  [[ ! -L "$autoload" && -f "$catalog" && ! -L "$catalog" && ! -L "$managed" ]]
  staged=$(mktemp "$autoload/.callcenter.XXXXXXXX")
  trap 'rm -f -- "$staged"' EXIT
  if ! awk '
    /^[[:space:]]*<(queues|agents|tiers)>[[:space:]]*$/ {
      section = $0
      gsub(/[^a-z]/, "", section)
      opened[section]++
    }
    section && /^[[:space:]]*<X-PRE-PROCESS[[:space:]]/ && index($0, "data=\"nexvary-callcenter/" section "/*.xml\"") {
      included[section]++
    }
    /^[[:space:]]*<\/(queues|agents|tiers)>[[:space:]]*$/ {
      tag = $0
      gsub(/[^a-z]/, "", tag)
      if (tag != section || included[section] > 1) exit 1
      if (!included[section])
        printf "    <X-PRE-PROCESS cmd=\"include\" data=\"nexvary-callcenter/%s/*.xml\"/>\n", section
      closed[section]++
      section = ""
    }
    { print }
    END {
      split("queues agents tiers", tags)
      for (i in tags) if (opened[tags[i]] != 1 || closed[tags[i]] != 1) exit 1
    }
  ' "$catalog" > "$staged"; then
    printf '[FS-INIT] The call center catalog requires operator review.\n' >&2
    return 1
  fi
  install -d -o root -g nexvary-pbx -m 2770 "$managed"
  for section in queues agents tiers; do
    [[ ! -L "$managed/$section" ]]
    install -d -o root -g nexvary-pbx -m 2770 "$managed/$section"
  done
  chown root:nexvary-pbx "$staged"
  chmod 0640 "$staged"
  mv -fT -- "$staged" "$catalog"
)

# ── Initialise config volume on first run ─────────────────────────────────────
if [[ ! -f "${FS_CONF}/freeswitch.xml" ]]; then
  printf '[FS-INIT] Populating %s from image defaults...\n' "${FS_CONF}"
  if [[ "${FREESWITCH_MANAGE_TENANT_XML:-false}" == 'true' ]]; then
    initial_config="$(mktemp -d "${FS_CONF}/.initial-config.XXXXXX")"
    trap 'rm -rf -- "$initial_config"' EXIT
    cp -r "${FS_DEFAULT_CONF}/." "${initial_config}/"
    internal_profile="${initial_config}/sip_profiles/internal.xml"
    sed -i \
      -e '/^[[:space:]]*<param name="force-register-domain"/d' \
      -e '/^[[:space:]]*<param name="force-register-db-domain"/d' \
      -e '/^[[:space:]]*<param name="force-subscription-domain"/d' \
      -e 's/<param name="auth-calls"[^>]*>/<param name="auth-calls" value="true"\/>/' \
      "$internal_profile"
    grep -Eq '^[[:space:]]*<param name="auth-calls" value="true"/>' "$internal_profile"
    cp -r "${initial_config}/." "${FS_CONF}/"
    rm -rf -- "$initial_config"
    trap - EXIT
  else
    cp -r "${FS_DEFAULT_CONF}/." "${FS_CONF}/"
  fi
fi

# Apply our overlay (event_socket.conf.xml, sofia profile tweaks, etc.)
if [[ -d "${FS_OVERRIDE_CONF}" ]]; then
  cp -r "${FS_OVERRIDE_CONF}/." "${FS_CONF}/"
fi

# ── Write vars.xml with secrets from environment ──────────────────────────────
# FreeSWITCH resolves $${varname} at XML parse time from this file.
: "${FREESWITCH_ESL_PASSWORD:?FREESWITCH_ESL_PASSWORD must be set}"
: "${DOMAIN:=localhost}"

cat > "${FS_CONF}/vars.xml" <<VARS
<include>
  <!-- Injected by Docker entrypoint — do not edit manually -->
  <X-PRE-PROCESS cmd="set" data="default_password=${FREESWITCH_ESL_PASSWORD}"/>
  <X-PRE-PROCESS cmd="set" data="domain=${DOMAIN}"/>
  <X-PRE-PROCESS cmd="set" data="local_ip_v4=\$\${local_ip_v4}"/>
  <X-PRE-PROCESS cmd="set" data="external_rtp_ip=auto-nat"/>
  <X-PRE-PROCESS cmd="set" data="external_sip_ip=auto-nat"/>
  <X-PRE-PROCESS cmd="set" data="global_codec_prefs=OPUS,PCMU,PCMA"/>
  <X-PRE-PROCESS cmd="set" data="outbound_codec_prefs=OPUS,PCMU,PCMA"/>
  <X-PRE-PROCESS cmd="set" data="internal_sip_port=5060"/>
  <X-PRE-PROCESS cmd="set" data="internal_tls_port=5061"/>
  <X-PRE-PROCESS cmd="set" data="external_sip_port=5080"/>
  <X-PRE-PROCESS cmd="set" data="external_tls_port=5081"/>
  <X-PRE-PROCESS cmd="set" data="rtp_start_port=16384"/>
  <X-PRE-PROCESS cmd="set" data="rtp_end_port=16484"/>
</include>
VARS

# ── Secure group-based access for tenant config directories ──────────────────
# The app container (uid 1001, member of nexvary-pbx GID 2000) writes per-tenant
# extension, dialplan and gateway files. FreeSWITCH (root) reads them.
# Mode 2770 (setgid): owner=root, group=nexvary-pbx, other=none.
# Setgid ensures new files inherit the group so app-written files are readable.
for _dir in directory dialplan sip_profiles/external ivr_menus; do
  mkdir -p "${FS_CONF}/${_dir}"
  chown -R root:nexvary-pbx "${FS_CONF}/${_dir}"
  find "${FS_CONF}/${_dir}" -type d -exec chmod 2770 {} \;
done

if [[ "${FREESWITCH_MANAGE_TENANT_XML:-false}" == 'true' ]]; then
  prepare_managed_callcenter "$FS_CONF"
  profile_dir="${FS_CONF}/sip_profiles/nexvary"
  profile_loader="${FS_CONF}/sip_profiles/90-nexvary-managed-profiles.xml"
  [[ ! -L "${FS_CONF}/sip_profiles" && ! -L "$profile_dir" && ! -L "$profile_loader" ]]
  install -d -o root -g nexvary-pbx -m 2770 "$profile_dir"
  profile_include=$'<include>\n  <X-PRE-PROCESS cmd="include" data="nexvary/*.xml"/>\n</include>'
  legacy_profile_include='<include><X-PRE-PROCESS cmd="include" data="nexvary/*.xml"/></include>'
  if [[ -e "$profile_loader" ]]; then
    current_profile_include=$(<"$profile_loader")
    if [[ "$current_profile_include" != "$profile_include" && "$current_profile_include" != "$legacy_profile_include" ]]; then
      printf '[FS-INIT] An operator-defined Sofia profile loader already exists.\n' >&2
      exit 1
    fi
  fi
  printf '%s\n' "$profile_include" > "$profile_loader"
  chmod 0644 "$profile_loader"
fi

# ── Ensure required directories exist ─────────────────────────────────────────
mkdir -p "${FS_LOG}" "${FS_DATA}/recordings" "${FS_DATA}/storage" "${FS_DATA}/db"
if [ -L "${FS_DATA}/recordings" ]; then
  printf '%s\n' 'The recordings directory must not be a symbolic link.' >&2
  exit 1
fi
install -d -o root -g nexvary-pbx -m 2770 "${FS_DATA}/recordings"

printf '[FS-INIT] Starting FreeSWITCH (domain=%s)...\n' "${DOMAIN}"
exec freeswitch \
  -nonat \
  -nf \
  -nc \
  -conf   "${FS_CONF}" \
  -log    "${FS_LOG}" \
  -db     "${FS_DATA}/db" \
  -recordings "${FS_DATA}/recordings" \
  -storage    "${FS_DATA}/storage" \
  "$@"
