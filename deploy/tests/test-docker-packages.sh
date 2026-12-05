#!/usr/bin/env bash
set -euo pipefail

# shellcheck source=deploy/docker-packages.sh
source "$(dirname "${BASH_SOURCE[0]}")/../docker-packages.sh"
tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
state=$tmp/apt
calls=$tmp/calls
expected=9DC858229FC7DD38854AE2D88D81803C0EBFCD88

dpkg() { [[ "$1" == --print-architecture ]]; echo amd64; }
curl() {
  printf 'download\n' >> "$calls"
  [[ "${failure:-}" != download ]] || return 1
  printf 'fixture key\n' > "${@: -1}"
}
gpg() {
  printf 'pub:::::::::\n'
  printf 'fpr:::::::::%s:\n' "${fingerprint_fixture:-$expected}"
}
apt-get() {
  printf '%s\n' "$*" >> "$calls"
  if [[ "${failure:-}" == update && "${*: -1}" == update ]]; then return 1; fi
  if [[ "${failure:-}" == install && "$1" == install ]]; then return 1; fi
}

run() { nx_install_docker_packages "$state" debian bookworm docker-compose-plugin; }

failure=download
if run; then exit 1; fi
test ! -d "$state"

failure=
fingerprint_fixture=BAD
if run; then exit 1; fi
test ! -d "$state"
if grep -Eq 'install|update' "$calls"; then exit 1; fi

fingerprint_fixture=$expected
for failure in update install; do
  if run; then exit 1; fi
  test ! -e "$state/keyrings/nexvary-docker.asc"
  test ! -e "$state/sources.list.d/nexvary-docker.sources"
done

failure=
run
grep -q '^Suites: bookworm$' "$state/sources.list.d/nexvary-docker.sources"
grep -q '^Signed-By: ' "$state/sources.list.d/nexvary-docker.sources"
run

failure=install
if run; then exit 1; fi
test -s "$state/keyrings/nexvary-docker.asc"
test -s "$state/sources.list.d/nexvary-docker.sources"
printf 'Docker package fixture passed download, wrong key, APT failure, cleanup and retry.\n'
