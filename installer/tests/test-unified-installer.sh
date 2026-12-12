#!/usr/bin/env bash
set -euo pipefail

# The fixture mimics native install paths. Run only inside disposable Debian.
[[ "$EUID" == 0 && -f /.dockerenv && ! -e /etc/nexvary && ! -e /var/www/nexvary-cx &&
   ! -e /opt/nexvary-cx && ! -e /run/nexvary && ! -e /var/run/docker.sock ]]
source_root="$1"
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
cp -a "$source_root/installer" "$fixture/"
cp "$source_root/"{install-cx.sh,INSTALL-NEXVARY.sh,UPDATE-NEXVARY.sh} "$fixture/"
printf -v previous '%040d' 1
printf -v target '%040d' 2
printf '%s\n' "$target" > "$fixture/installer/RELEASE"
app=/var/www/nexvary-cx

run() { bash "$fixture/install-cx.sh" "$@"; }
expect() {
  local expected="$1"
  shift
  run "$@" > "$fixture/output"
  grep -Fq -- "$expected" "$fixture/output"
}
reject() {
  local expected="$1"
  shift
  if run "$@" > "$fixture/output" 2>&1; then
    printf 'Unexpected success for %s\n' "$expected" >&2
    return 1
  fi
  grep -Fq -- "$expected" "$fixture/output"
}

expect 'deployment=fresh' --check
expect 'fresh_platform_supported=yes' status
clean_args=(--domain=pbx.example.test --new-database=nexvary_cx_clean_fixture)
expect 'deployment=fresh' --clean-plan "${clean_args[@]}"
grep -Eq '^plan_sha256=[a-f0-9]{64}$' "$fixture/output"
reject 'owner-approved digest' --clean-install "${clean_args[@]}" --approve-plan=wrong
reject 'isolated database name' --clean-plan --domain=pbx.example.test --new-database=postgres
mkdir /srv/nexvary-fixture
printf '{"name":"nexvary/nexvary-cx-cloud"}\n' > /srv/nexvary-fixture/composer.json
expect 'legacy_app_path=/srv/nexvary-fixture' --status
reject 'reviewed migration plan' --clean-plan "${clean_args[@]}"
rm -- /srv/nexvary-fixture/composer.json
rmdir -- /srv/nexvary-fixture

expect 'dry_run=validated operation=install' --dry-run --for=install --domain=pbx.example.test
expect 'dry_run=validated operation=install' --dry-run --for=install --domain=pbx.example.test --profile=debian-base
expect 'dry_run=validated operation=install' --dry-run --for=install --domain=pbx.example.test --pcre2=10.49
reject 'strict fresh profile' --dry-run --for=install --domain=pbx.example.test --pcre2=any
reject 'strict fresh profile' --dry-run --for=install --domain=pbx.example.test --pcre2=10.49 --profile=debian-base
reject 'Unknown installation profile' --dry-run --for=install --domain=pbx.example.test --profile=unknown
reject 'fully qualified domain name' --dry-run --for=install '--domain=bad host'
reject 'not valid for this operation' --status --bundle=unused
mkdir -p /opt/nexvary-cx
expect 'deployment=legacy' --status
mkdir -p "$app" /etc/nexvary
expect 'deployment=mixed' --status
rmdir /opt/nexvary-cx
touch "$app/artisan"
printf 'APP_URL="http://pbx.example.test"\n' > "$app/.env"
expect 'deployment=legacy' --status
printf '%s\n' "$previous" >/etc/nexvary/installed_revision
chmod 0666 /etc/nexvary/installed_revision
expect 'deployment=unclassified' --status
chmod 0644 /etc/nexvary/installed_revision
printf 'FREESWITCH_FUSIONPBX=true\n' >> "$app/.env"
expect 'deployment=managed-pbx' --status
printf 'APP_URL="http://pbx.example.test"\nFREESWITCH_HOST=127.0.0.1\n' > "$app/.env"
expect 'deployment=native' --check
reject 'does not support this native operation' --dry-run --for=install --domain=pbx.example.test --profile=debian-base
reject 'does not support this native operation' --install --domain=pbx.example.test
reject 'exact detected revision' --dry-run --for=upgrade "--upgrade-from=$target"
reject 'explicit private snapshot' --dry-run --for=rollback --snapshot=/tmp/unknown
mkdir -p "$fixture/archive/installer"
cp "$fixture/installer/RELEASE" "$fixture/archive/installer/"
cat > "$fixture/archive/INSTALL-NEXVARY.sh" <<'INSTALLER'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$JOURNAL"
INSTALLER
export JOURNAL="$fixture/delegation"
(cd "$fixture/archive" && sha256sum INSTALL-NEXVARY.sh installer/RELEASE > SHA256SUMS)
tar -C "$fixture" -czf "$fixture/target.tar.gz" archive
digest=$(sha256sum < "$fixture/target.tar.gz")
args=("--bundle=$fixture/target.tar.gz" "--upgrade-from=$previous" "--sha256=${digest%% *}")
snapshot=/var/backups/nexvary/pre-upgrade-fixture
install -d -m 0700 "$snapshot"
cp "$app/.env" "$snapshot/.env"
printf '%s\n' "$previous" > "$snapshot/source-revision"
(cd "$snapshot" && sha256sum ./.env ./source-revision > SHA256SUMS)
expect 'dry_run=validated operation=rollback' --dry-run --for=rollback "--snapshot=$snapshot"
printf 'tampered\n' >> "$snapshot/.env"
reject 'checksum verification failed' --dry-run --for=rollback "--snapshot=$snapshot"

expect 'dry_run=validated operation=upgrade' --dry-run --for=upgrade "${args[@]}"
if [[ -e "$JOURNAL" || -e /run/nexvary ]] || compgen -G '/var/log/nexvary-update-*.log' >/dev/null; then
  printf '%s\n' 'Dry run left a persistent change.' >&2
  exit 1
fi

printf '%s\n' "$previous" > "$fixture/installer/RELEASE"
reject 'different pinned target' --dry-run --for=upgrade "${args[@]}"
printf '%040d\n' 3 > "$fixture/installer/RELEASE"
reject 'does not match the expected target' --dry-run --for=upgrade "${args[@]}"
printf '%s\n' "$target" > "$fixture/installer/RELEASE"
expect 'Delegating to bundle installer' --upgrade "${args[@]}"
grep -Fxq -- '--managed-only' "$JOURNAL"
grep -Fxq -- '--domain=pbx.example.test' "$JOURNAL"
grep -Fxq -- "--upgrade-from=$previous" "$JOURNAL"
# The existing installer checks the deployment again before its first phase.
if bash "$fixture/INSTALL-NEXVARY.sh" --fresh-only --domain=pbx.example.test > "$fixture/output" 2>&1; then
  printf '%s\n' 'Native installer accepted a new install on an occupied host.' >&2
  exit 1
fi
grep -Fq 'no longer eligible for a fresh installation' "$fixture/output"
if bash "$fixture/INSTALL-NEXVARY.sh" --managed-only "--upgrade-from=$target" \
    --domain=pbx.example.test > "$fixture/output" 2>&1; then
  printf '%s\n' 'Native installer ignored a stale upgrade revision.' >&2
  exit 1
fi
grep -Fq 'changed before the upgrade lock was acquired' "$fixture/output"

# Restore the approved files only when the affected services are stopped.
cp "$app/.env" "$snapshot/.env"
printf '# rollback fixture\n' >> "$snapshot/.env"
(cd "$snapshot" && sha256sum ./.env ./source-revision > SHA256SUMS)
mkdir "$fixture/bin"
cat > "$fixture/bin/systemctl" <<'SYSTEMCTL'
#!/usr/bin/env bash
printf '%s\n' "${UNIT_STATE:-active}"
SYSTEMCTL
chmod +x "$fixture/bin/systemctl"
export PATH="$fixture/bin:$PATH"
reject 'authorized maintenance window' --rollback "--snapshot=$snapshot"
export UNIT_STATE=inactive
run --rollback "--snapshot=$snapshot"
grep -Fxq '# rollback fixture' "$app/.env"

# The repair command can start inactive application units only after infrastructure is available.
cat > "$fixture/bin/systemctl" <<'SYSTEMCTL'
#!/usr/bin/env bash
case "$1" in
  is-active)
    [[ "$3" != php8.3-fpm && ! ( "$3" == postgresql && "${INFRA_DOWN:-}" == 1 ) ]] ;;
  show) printf '%s\n' loaded ;;
  start) shift; printf '%s\n' "$@" > "$REPAIR_JOURNAL" ;;
  *) exit 1 ;;
esac
SYSTEMCTL
printf '#!/usr/bin/env bash\n[[ "$*" == "-t -q" ]]\n' > "$fixture/bin/nginx"
chmod +x "$fixture/bin/nginx"
export REPAIR_JOURNAL="$fixture/started"
# The isolated fixture tests dispatch and service selection without a running application.
cat >> "$fixture/installer/lib/operations.sh" <<'VERIFY'

nx_op_verify() { [[ -f "$REPAIR_JOURNAL" ]]; }
VERIFY
expect 'dry_run=validated operation=repair' --dry-run --for=repair
INFRA_DOWN=1 reject 'Review the unavailable infrastructure unit' repair
[[ ! -e "$REPAIR_JOURNAL" ]]
cp "$app/.env" "$fixture/before-repair"
run repair
[[ "$(<"$REPAIR_JOURNAL")" == php8.3-fpm ]]
cmp -s "$fixture/before-repair" "$app/.env"

printf '%s\n' 'Unified installer inventory, admission, delegation, repair and rollback passed.'
