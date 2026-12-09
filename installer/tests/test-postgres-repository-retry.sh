#!/usr/bin/env bash
set -euo pipefail

test "$EUID" -eq 0
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
install -d -m 0700 "$fixture/gnupg"
mkdir "$fixture/keyrings" "$fixture/sources"
gpg --homedir "$fixture/gnupg" --batch --passphrase '' --quick-gen-key 'PGDG retry fixture <fixture@example.invalid>' ed25519 sign 1d
gpg --homedir "$fixture/gnupg" --batch --armor --export > "$fixture/archive-key"

exercise_repository_retry() {
  set -euo pipefail
  local fixture="$1" root="$2"
  mount --make-rprivate /
  mount --bind "$fixture/keyrings" /usr/share/keyrings
  mount --bind "$fixture/sources" /etc/apt/sources.list.d
  # shellcheck source=installer/lib/debian.sh
  source "$root/installer/lib/debian.sh"
  nx_step() { :; }
  nx_ok() { :; }
  nx_fatal() { return 1; }
  nx_spinner_start() { :; }
  nx_spinner_stop() { :; }
  nx_log_passthrough() { cat; }
  nx_apt_update() { :; }
  _apt() { :; }
  systemctl() { :; }

  curl() { return 7; }
  local keyring=/usr/share/keyrings/postgresql-keyring.gpg
  local list=/etc/apt/sources.list.d/pgdg.list
  : > "$keyring"
  if nx_install_postgresql_debian; then
    printf 'An interrupted archive-key download passed.\n' >&2
    return 1
  fi
  test ! -s "$keyring" && test ! -e "$list"
  test "$(find /usr/share/keyrings -maxdepth 1 -type f | wc -l)" -eq 1

  curl() { cat "$fixture/archive-key"; }
  nx_install_postgresql_debian
  test -s "$keyring"
  grep -Fq -- "signed-by=$keyring" "$list"
  gpg --homedir "$fixture/gnupg" --batch --show-keys "$keyring" >/dev/null
  printf 'PostgreSQL archive-key retry replaced the failed keyring and published the APT source.\n'
}

export -f exercise_repository_retry
unshare --mount -- bash -c 'exercise_repository_retry "$@"' bash "$fixture" "$root"
