#!/usr/bin/env bash
set -euo pipefail

test "$EUID" -eq 0
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
umask 077
mkdir -p "$fixture"/{etc/nexvary,log,run,srv/nexvary-cx-managed/.git,payload/installer}
cp /etc/passwd /etc/group "$fixture/etc/"
openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$fixture/publisher-private.pem"
openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$fixture/unknown-private.pem"
openssl pkey -in "$fixture/publisher-private.pem" -pubout -out "$fixture/etc/nexvary/update-publisher.pem"

exercise_updates() {
  set -euo pipefail
  local fixture="$1" root="$2"
  mount --make-rprivate /
  mount --bind "$fixture/etc" /etc
  mount --bind "$fixture/log" /var/log
  mount --bind "$fixture/run" /run
  mount --bind "$fixture/srv" /srv

  export UPDATE_FIXTURE_MARKER="$fixture/invoked"
  export UPDATE_FIXTURE_FAILURE="$fixture/fail"
  printf -v installed '%040d' 1
  printf -v target '%040d' 2
  printf -v incompatible '%040d' 3
  printf '%s\n' "$installed" >/etc/nexvary/installed_revision
  printf '%s\n' "$installed" >/srv/nexvary-cx-managed/.git/HEAD
  printf '%s\n' "$target" > "$fixture/payload/installer/RELEASE"
  cat > "$fixture/payload/INSTALL-NEXVARY.sh" <<'INSTALLER'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$UPDATE_FIXTURE_MARKER"
test ! -e "$UPDATE_FIXTURE_FAILURE"
INSTALLER
  (cd "$fixture/payload" && sha256sum INSTALL-NEXVARY.sh installer/RELEASE > SHA256SUMS)
  tar -C "$fixture" -czf "$fixture/update.tar.gz" payload
  digest=$(sha256sum < "$fixture/update.tar.gz")
  digest=${digest%% *}
  publisher=$(openssl pkey -pubin -in /etc/nexvary/update-publisher.pem -outform DER | sha256sum)
  publisher=${publisher%% *}

  sign() {
    local sequence="$1" from="$2" key="${3:-publisher}"
    printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=%s\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
      "$publisher" "$sequence" "$from" "$target" "$digest" > "$fixture/update.manifest"
    openssl dgst -sha256 -sign "$fixture/$key-private.pem" -out "$fixture/update.sig" "$fixture/update.manifest"
  }
  run_update() {
    bash "$root/UPDATE-NEXVARY.sh" "--bundle=$fixture/update.tar.gz" "--upgrade-from=$installed" "$@"
  }
  expect_rejection() {
    local expected="$1"
    shift
    if run_update "$@" > "$fixture/output" 2>&1; then
      printf 'Unexpected admission for rejection case: %s\n' "$expected" >&2
      return 1
    fi
    grep -Fq -- "$expected" "$fixture/output"
    test ! -e "$UPDATE_FIXTURE_MARKER"
  }
  local metadata=("--manifest=$fixture/update.manifest" "--signature=$fixture/update.sig")

  sign 10 "$installed"
  run_update "${metadata[@]}" --check-only "--target=$target"
  test ! -e "$UPDATE_FIXTURE_MARKER"
  test ! -e /etc/nexvary/update-sequence
  test ! -e /run/nexvary
  test -z "$(ls -A /var/log)"
  expect_rejection 'does not match the expected target' "${metadata[@]}" --check-only "--target=$incompatible"

  expect_rejection '--manifest and --signature' "--sha256=$digest"
  sign 10 "$installed" unknown
  expect_rejection 'publisher signature failed' "${metadata[@]}"
  authorized_publisher="$publisher"
  printf -v publisher '%064d' 0
  sign 10 "$installed"
  expect_rejection 'unsupported format or publisher identity' "${metadata[@]}"
  publisher="$authorized_publisher"
  sign 10 "$installed"
  printf 'unexpected\n' >> "$fixture/update.manifest"
  expect_rejection 'publisher signature failed' "${metadata[@]}"
  sign 10 "$incompatible"
  expect_rejection 'incompatible with the installed revision' "${metadata[@]}"
  sign 10 "$installed"
  cp -- "$fixture/update.tar.gz" "$fixture/original.tar.gz"
  printf '\x00' >> "$fixture/update.tar.gz"
  expect_rejection 'does not match the trusted digest' "${metadata[@]}"
  mv -- "$fixture/original.tar.gz" "$fixture/update.tar.gz"

  touch "$UPDATE_FIXTURE_FAILURE"
  if run_update "${metadata[@]}" --reuse-cert > "$fixture/output" 2>&1; then
    printf 'The failed installer was reported successful.\n' >&2
    return 1
  fi
  grep -Fxq -- '--reuse-cert' "$UPDATE_FIXTURE_MARKER"
  grep -Fxq -- "10 $target $digest" /etc/nexvary/update-sequence
  rm -f -- "$UPDATE_FIXTURE_FAILURE" "$UPDATE_FIXTURE_MARKER"
  sign 9 "$installed"
  expect_rejection 'would downgrade or reuse' "${metadata[@]}"
  old_target="$target"
  target="$incompatible"
  sign 10 "$installed"
  expect_rejection 'would downgrade or reuse' "${metadata[@]}"
  target="$old_target"
  sign 10 "$installed"
  run_update "${metadata[@]}" --reuse-cert
  grep -Fxq -- '--reuse-cert' "$UPDATE_FIXTURE_MARKER"
  rm -- "$UPDATE_FIXTURE_MARKER"
  expect_rejection 'does not contain the managed updater' "${metadata[@]}" --managed-fusionpbx --check-only

  printf 'raise SystemExit("check-only executed the managed updater")\n' > "$fixture/payload/installer/managed-update.py"
  (cd "$fixture/payload" && sha256sum INSTALL-NEXVARY.sh installer/RELEASE installer/managed-update.py > SHA256SUMS)
  tar -C "$fixture" -czf "$fixture/update.tar.gz" payload
  digest=$(sha256sum < "$fixture/update.tar.gz")
  digest=${digest%% *}
  sign 11 "$installed"
  run_update "${metadata[@]}" --managed-fusionpbx --check-only
  test ! -e "$UPDATE_FIXTURE_MARKER"
  grep -q '^10 ' /etc/nexvary/update-sequence

  printf 'Signed updater enforced publisher identity, compatibility, integrity and downgrade protection.\n'
}

export -f exercise_updates
unshare --mount -- bash -c 'exercise_updates "$@"' bash "$fixture" "$root"
