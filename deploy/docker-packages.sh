#!/usr/bin/env bash

# Install Engine and Compose from Docker's signed APT repository.
nx_install_docker_packages() (
  set -euo pipefail
  local apt_root=$1 distribution=$2 suite=$3
  shift 3

  local workspace added_key=no added_source=no architecture fingerprint
  local key=$apt_root/keyrings/nexvary-docker.asc
  local source=$apt_root/sources.list.d/nexvary-docker.sources
  case "$distribution/$suite" in
    debian/bookworm|debian/trixie|ubuntu/jammy|ubuntu/noble) ;;
    *) printf 'Docker package bootstrap is unavailable for %s/%s. Install Docker Engine and Compose first.\n' "$distribution" "$suite" >&2; return 1 ;;
  esac
  architecture="$(dpkg --print-architecture)" || return 1
  case "$architecture" in
    amd64|arm64|armhf|ppc64el|s390x) ;;
    *) printf 'Unsupported Docker package architecture: %s\n' "$architecture" >&2; return 1 ;;
  esac

  workspace="$(mktemp -d)" || return 1
  # shellcheck disable=SC2317,SC2329
  cleanup_docker_repository() {
    local status=$?
    if (( status != 0 )); then
      if [[ "$added_source" == yes ]]; then rm -f -- "$source"; fi
      if [[ "$added_key" == yes ]]; then rm -f -- "$key"; fi
    fi
    rm -rf -- "$workspace"
  }
  trap cleanup_docker_repository EXIT

  if ! command -v gpg >/dev/null || ! command -v curl >/dev/null; then
    apt-get -o APT::Update::Error-Mode=any update || return 1
    apt-get install -y --no-install-recommends ca-certificates curl gpg || return 1
  fi
  curl --proto '=https' --proto-redir '=https' --fail --silent --show-error --location --retry 2 --max-time 60 \
    "https://download.docker.com/linux/$distribution/gpg" -o "$workspace/docker.asc" || return 1
  fingerprint="$(gpg --homedir "$workspace" --batch --with-colons --show-keys "$workspace/docker.asc" |
    awk -F: '$1=="pub" {primary=1} $1=="fpr" && primary {print $10; primary=0}')" || return 1
  if [[ "$fingerprint" != 9DC858229FC7DD38854AE2D88D81803C0EBFCD88 ]]; then
    printf 'Docker APT signing key fingerprint mismatch.\n' >&2
    return 1
  fi

  cat > "$workspace/docker.sources" <<SOURCE
Types: deb
URIs: https://download.docker.com/linux/$distribution
Suites: $suite
Components: stable
Architectures: $architecture
Signed-By: $key
SOURCE

  install -d -m 0755 "$apt_root/keyrings" "$apt_root/sources.list.d" || return 1
  if [[ -e "$key" || -L "$key" ]]; then
    [[ ! -L "$key" ]] && cmp -s "$key" "$workspace/docker.asc" || return 1
  else
    added_key=yes
    install -m 0644 "$workspace/docker.asc" "$key" || return 1
  fi
  if [[ -e "$source" || -L "$source" ]]; then
    [[ ! -L "$source" ]] && cmp -s "$source" "$workspace/docker.sources" || return 1
  else
    added_source=yes
    install -m 0644 "$workspace/docker.sources" "$source" || return 1
  fi

  apt-get -o APT::Update::Error-Mode=any update || return 1
  apt-get install -y --no-install-recommends "$@" || return 1
)
