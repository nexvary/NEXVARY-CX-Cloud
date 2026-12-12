#!/bin/bash
# Template. Generate a pinned bootstrap with installer/generate-bootstrap.sh.
# Keep execution inside a function so a truncated download cannot run it.
set -euo pipefail

main() (
  set +x
  umask 077
  export PATH=/usr/sbin:/usr/bin:/sbin:/bin
  local version='@VERSION@' commit='@COMMIT@' digest='@SHA256@' url='@URL@'
  local base=/opt/nexvary/bootstrap bin=/usr/local/bin/nexvary stage='' wrapper=''
  local release archive

  fail() { printf '[bootstrap] %s\n' "$*" >&2; exit 1; }
  trap '[[ -z "$stage" ]] || rm -rf -- "$stage"; [[ -z "$wrapper" ]] || rm -f -- "$wrapper"' EXIT

  [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[a-zA-Z0-9.]+)?$ &&
     "$commit" =~ ^[a-f0-9]{40}$ && "$digest" =~ ^[a-f0-9]{64}$ &&
     "$url" =~ ^https://[a-zA-Z0-9.-]+/[a-zA-Z0-9./_-]+$ &&
     ( "${url##*/}" == "nexvary-cx-${version}.tar.gz" ||
       "${url##*/}" == "nexvary-cx-${version}-trixie-amd64.tar.gz" ||
       "${url##*/}" == "nexvary-cx-${version}-bookworm-amd64.tar.gz" ) ]] ||
    fail 'Unbuilt bootstrap. Use a generated bootstrap for an approved fixed release.'
  [[ $# -eq 0 && $EUID -eq 0 ]] || fail 'Run the generated bootstrap with sudo bash and no arguments.'

  # shellcheck source=/dev/null
  . /etc/os-release
    [[ "${ID:-}:$(uname -m):$(dpkg --print-architecture 2>/dev/null)" == debian:x86_64:amd64 ]] ||
    fail 'The two-command fresh installer requires Debian 12 or Debian 13.8, amd64.'
  case "${VERSION_ID:-}:${VERSION_CODENAME:-}" in
    12:bookworm) ;;
    13:trixie) [[ -r /etc/debian_version && "$(< /etc/debian_version)" == 13.8 ]] ||
      fail 'The Trixie candidate requires Debian 13.8.' ;;
    *) fail 'The two-command fresh installer requires Debian 12 or Debian 13.8, amd64.' ;;
  esac

  local packaged=no
  if [[ "${url##*/}" != "nexvary-cx-${version}.tar.gz" ]]; then
    [[ "${url##*/}" == "nexvary-cx-${version}-${VERSION_CODENAME}-amd64.tar.gz" ]] ||
      fail 'The selected package is for a different Debian suite.'
    packaged=yes
  fi

  trusted_dir() {
    local path="$1" uid mode
    [[ -d "$path" && ! -L "$path" ]] || fail "Unsafe directory: $path"
    read -r uid mode < <(stat -c '%u %a' -- "$path")
    [[ "$uid" == 0 ]] && (( (8#$mode & 8#022) == 0 )) || fail "Unsafe directory: $path"
  }

  trusted_dir /opt
  trusted_dir /usr/local
  if [[ ! -e /opt/nexvary && ! -L /opt/nexvary ]]; then install -d -m 0755 /opt/nexvary; fi
  trusted_dir /opt/nexvary
  if [[ ! -e "$base" && ! -L "$base" ]]; then mkdir -m 0700 -- "$base" || [[ -d "$base" ]]; fi
  trusted_dir "$base"
  trusted_dir "${bin%/*}"
  [[ ! -L "$base/lock" && ( ! -e "$base/lock" || -f "$base/lock" ) ]] || fail 'Unsafe bootstrap lock.'
  exec 9>>"$base/lock"
  flock -n 9 || fail 'Another bootstrap is active.'
  if [[ -e "$bin" || -L "$bin" ]]; then
    [[ -f "$bin" && ! -L "$bin" && -O "$bin" ]] || fail 'Review the existing nexvary command.'
    grep -qxF '# Managed by NEXVARY pinned bootstrap' "$bin" || fail 'Review the existing nexvary command.'
  fi

  command -v curl >/dev/null && [[ -s /etc/ssl/certs/ca-certificates.crt ]] ||
    fail 'The download requires curl and the system CA trust bundle.'
  if ! command -v jq >/dev/null && ! command -v python3 >/dev/null; then
    fail 'Bundle verification requires the base image to include Python 3 or jq.'
  fi

  install_base_tools() {
    local apt_root="$stage/prerequisites"
    local plan="$stage/base-tools-plan" apply_plan="$stage/base-tools-apply-plan"
    local -a packages=() apt_options install_options
    command -v git >/dev/null || packages+=(git)
    command -v ss >/dev/null || packages+=(iproute2)
    command -v openssl >/dev/null || packages+=(openssl)
    (( ${#packages[@]} )) || return 0

    chmod 0711 "$stage"
    install -d -m 0755 "$apt_root" "$apt_root/lists" "$apt_root/archives"
    cat > "$apt_root/debian.list" <<SOURCES
deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian $VERSION_CODENAME main
deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian $VERSION_CODENAME-updates main
deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian-security $VERSION_CODENAME-security main
SOURCES
    chmod 0644 "$apt_root/debian.list"
    apt_options=(-o "Dir::Etc::sourcelist=$apt_root/debian.list" -o Dir::Etc::sourceparts=-
      -o "Dir::State::lists=$apt_root/lists" -o "Dir::Cache::archives=$apt_root/archives"
      -o APT::Get::List-Cleanup=0 -o Acquire::Retries=2)
    install_options=(--no-upgrade --no-install-recommends --no-remove install "${packages[@]}")
    local LC_ALL=C
    export LC_ALL
    export DEBIAN_FRONTEND=noninteractive
    apt-get "${apt_options[@]}" -qq -o APT::Update::Error-Mode=any update >/dev/null 2>&1 ||
      fail 'Base tools: signed Debian APT metadata failed. Check repository access and the clock.'
    check_base_tools_plan() {
      apt-get "${apt_options[@]}" -s "${install_options[@]}" > "$1" 2>&1 ||
        fail 'Base tools: Debian could not resolve the required tooling.'
      if grep -Eq '^((Remv|Purg) |Inst [^ ]+ \[)' "$1"; then
        fail 'Base tools: the package plan would upgrade or remove an existing package.'
      fi
    }
    check_base_tools_plan "$plan"
    apt-get "${apt_options[@]}" -qq -y --download-only "${install_options[@]}" >/dev/null 2>&1 ||
      fail 'Base tools: Debian could not resolve or download the required tooling.'
    check_base_tools_plan "$apply_plan"
    cmp -s <(awk '/^(Inst|Conf) /' "$plan") <(awk '/^(Inst|Conf) /' "$apply_plan") ||
      fail 'Base tools: the package plan changed after download. Review it before retrying.'
    apt-get "${apt_options[@]}" -qq -y --no-download "${install_options[@]}" >/dev/null 2>&1 ||
      fail 'Base tools: the verified Debian tool packages could not be installed. Review dpkg.'
  }

  verify_manifest() {
    if command -v jq >/dev/null; then
      jq -e --arg version "$version" --arg commit "$commit" '
        .version == $version and .commit == $commit and
        (.tree | type == "string" and test("^[0-9a-f]{40}$")) and
        .artifact == "native-installer-rehearsal" and .application_source == "fetch-pinned-commit" and
        .release_marker == "installer/RELEASE" and .checksums == "SHA256SUMS"
      ' RELEASE-MANIFEST.json >/dev/null 2>&1
    else
      python3 -I - "$version" "$commit" >/dev/null 2>&1 <<'PYTHON'
import json
import re
import sys

with open("RELEASE-MANIFEST.json", encoding="utf-8") as stream:
    manifest = json.load(stream)
expected = {
    "version": sys.argv[1], "commit": sys.argv[2],
    "artifact": "native-installer-rehearsal",
    "application_source": "fetch-pinned-commit",
    "release_marker": "installer/RELEASE", "checksums": "SHA256SUMS",
}
tree = manifest.get("tree")
sys.exit(0 if isinstance(tree, str) and re.fullmatch("[0-9a-f]{40}", tree)
         and all(manifest.get(key) == val for key, val in expected.items()) else 1)
PYTHON
    fi
  }

  verify() (
    cd -- "$1" || return 1
    [[ -z "$(find . ! -type d ! -type f -print -quit)" ]] &&
      [[ -f SHA256SUMS && -f RELEASE-MANIFEST.json && -f install-cx.sh &&
         -f installer/nexvary-install.sh && -f installer/RELEASE ]] &&
      verify_manifest &&
      cmp -s installer/RELEASE <(printf '%s\n' "$commit") &&
      # Regenerate the inventory to check completeness as well as every hash.
      export LC_ALL=C &&
      find . -type f ! -path './SHA256SUMS' -print0 | sort -z | xargs -0 -r sha256sum > "$stage/actual" &&
      cmp -s SHA256SUMS "$stage/actual"
  )

  stage=$(mktemp -d -- "$base/.stage.XXXXXX")
  release="$base/$commit-$digest"
  if [[ -e "$release" || -L "$release" ]]; then
    trusted_dir "$release"
    archive="$release.tar.gz"
    [[ -f "$archive" && ! -L "$archive" ]] &&
      printf '%s  %s\n' "$digest" "$archive" | sha256sum --check --strict --status ||
      fail 'Cached release archive differs from the pinned release.'
    tar -xOzf "$archive" "nexvary-cx-${version}/SHA256SUMS" > "$stage/expected" &&
      cmp -s "$release/SHA256SUMS" "$stage/expected" && verify "$release" ||
      fail 'Cached release verification failed. Preserve it for operator review.'
  else
    archive="$stage/bundle.tar.gz"
    curl --disable --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
      --retry 2 --connect-timeout 10 --max-time 120 --max-filesize 134217728 \
      --output "$archive" "$url" 2>/dev/null || fail 'Archive download failed. Check release availability and HTTPS connectivity.'
    printf '%s  %s\n' "$digest" "$archive" | sha256sum --check --strict --status ||
      fail 'Archive SHA-256 differs from the pinned release.'
    mkdir -- "$stage/release"
    tar -xzf "$archive" --strip-components=1 --no-same-owner --no-same-permissions -C "$stage/release" ||
      fail 'The verified archive could not be unpacked.'
    verify "$stage/release" || fail 'Release manifest, revision or file checksum verification failed.'
    tar -xOzf "$archive" "nexvary-cx-${version}/SHA256SUMS" > "$stage/expected" &&
      cmp -s "$stage/release/SHA256SUMS" "$stage/expected" ||
      fail 'The bundle top-level path does not match the pinned release.'
    mv -Tf -- "$archive" "$release.tar.gz"
    mv -T -- "$stage/release" "$release"
  fi

  install_base_tools
  if [[ "$packaged" == yes || -e "$release/installer/native" || -e "$release/installer/native-key.sha256" ]]; then
    # Only load verification code after checking the archive and complete file inventory.
    # shellcheck source=installer/lib/native-packages.sh
    source "$release/installer/lib/native-packages.sh"
    nx_verify_native_bundle "$release/installer" "$commit" "$VERSION_CODENAME" ||
      fail 'Signed native package verification failed. Check the release and Debian suite.'
  fi
  wrapper=$(mktemp -- "${bin%/*}/.nexvary.XXXXXX")
  {
    cat <<'WRAPPER'
#!/bin/bash
# Managed by NEXVARY pinned bootstrap
set -euo pipefail
if [[ $EUID -ne 0 ]]; then printf 'Run nexvary with sudo.\n' >&2; exit 1; fi
export PATH=/usr/sbin:/usr/bin:/sbin:/bin:/usr/local/bin
WRAPPER
    printf 'exec /bin/bash %q "$@"\n' "$release/install-cx.sh"
  } > "$wrapper"
  chmod 0755 "$wrapper"
  mv -Tf -- "$wrapper" "$bin"
  printf '[bootstrap] Ready for %s (%s). Run sudo nexvary install --domain=pbx.example.com\n' "$version" "$commit"
)
main "$@"
