#!/usr/bin/env bash
set -euo pipefail

# Run as root on a disposable host; the child installer only records its arguments.
test "$EUID" -eq 0
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
mkdir "$fixture/payload"
export UPDATE_FIXTURE_MARKER="$fixture/invocation"
cat > "$fixture/payload/INSTALL-NEXVARY.sh" <<'INSTALLER'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$UPDATE_FIXTURE_MARKER"
INSTALLER
(cd "$fixture/payload" && sha256sum INSTALL-NEXVARY.sh > SHA256SUMS)
tar -C "$fixture" -czf "$fixture/verified.tar.gz" payload
digest=$(sha256sum "$fixture/verified.tar.gz" | cut -d' ' -f1)
printf -v revision '%040d' 0
printf -v wrong '%064d' 0

reject() {
  local expected="$1"
  shift
  if bash "$root/UPDATE-NEXVARY.sh" "--upgrade-from=$revision" "$@" > "$fixture/output" 2>&1; then
    printf 'The updater accepted a rejected archive.\n' >&2
    return 1
  fi
  grep -Fq -- "$expected" "$fixture/output"
  test ! -e "$UPDATE_FIXTURE_MARKER"
}

reject '--sha256=' "--bundle=$fixture/verified.tar.gz"
reject 'does not match the trusted digest' "--bundle=$fixture/verified.tar.gz" "--sha256=$wrong"

printf '# changed after manifest\n' >> "$fixture/payload/INSTALL-NEXVARY.sh"
tar -C "$fixture" -czf "$fixture/invalid-manifest.tar.gz" payload
bad_manifest_digest=$(sha256sum "$fixture/invalid-manifest.tar.gz" | cut -d' ' -f1)
reject 'valid file manifest' "--bundle=$fixture/invalid-manifest.tar.gz" "--sha256=$bad_manifest_digest"

bash "$root/UPDATE-NEXVARY.sh" "--bundle=$fixture/verified.tar.gz" "--sha256=$digest" \
  "--upgrade-from=$revision" --domain=pbx.example.test --reuse-cert --yes
test -s "$UPDATE_FIXTURE_MARKER"
grep -Fxq -- '--reuse-cert' "$UPDATE_FIXTURE_MARKER"
grep -Fxq -- "--upgrade-from=$revision" "$UPDATE_FIXTURE_MARKER"
printf 'Updater verified both checksum boundaries before delegation.\n'
