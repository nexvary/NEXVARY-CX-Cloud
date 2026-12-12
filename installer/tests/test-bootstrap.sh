#!/usr/bin/env bash
set -euo pipefail

# Run on a disposable Debian 12 or 13.8 amd64 container with jq, curl, CA certificates, iproute2 and Git.
repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ "$EUID" == 0 && -f /.dockerenv && ! -e /opt/nexvary && ! -e /usr/local/bin/nexvary ]]
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
version=1.0.0-test.1
printf -v commit '%040d' 1
url="https://releases.example.test/nexvary-cx-$version.tar.gz"
tree="$fixture/nexvary-cx-$version"
mkdir -p "$tree/installer/lib"
cp "$repo/install-cx.sh" "$tree/"
sed -i '2a printf "wrapper_path=%s\\n" "$PATH"' "$tree/install-cx.sh"
cp "$repo/installer/nexvary-install.sh" "$tree/installer/"
printf '%s\n' "$commit" > "$tree/installer/RELEASE"
jq -n --arg version "$version" --arg commit "$commit" '{version:$version, commit:$commit, tree:$commit,
  artifact:"native-installer-rehearsal", application_source:"fetch-pinned-commit",
  release_marker:"installer/RELEASE", checksums:"SHA256SUMS"}' > "$tree/RELEASE-MANIFEST.json"

archive() {
  (cd "$tree" && find . -type f ! -path './SHA256SUMS' -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS)
  tar -C "$fixture" -czf "$fixture/bundle.tar.gz" "${tree##*/}"
}
generated() {
  local digest
  digest=$(sha256sum < "$1")
  bash "$repo/installer/generate-bootstrap.sh" "$version" "$commit" "${2:-${digest%% *}}" "$url" > "$fixture/bootstrap"
  bash -n "$fixture/bootstrap"
}
assert_rejected() {
  local message="$1"
  shift
  if "$@" > "$fixture/out" 2>&1; then
    printf 'Unexpected success. Expected %s\n' "$message" >&2
    return 1
  fi
  grep -F -- "$message" "$fixture/out"
}
curl() {
  [[ "${BLOCK_NETWORK:-}" == '' ]] || return 7
  local next='' path=''
  for arg; do
    if [[ "$next" == 1 ]]; then path="$arg"; next=''; fi
    if [[ "$arg" == --output ]]; then next=1; fi
  done
  cp -- "$BOOTSTRAP_FIXTURE_ARCHIVE" "$path"
}
command() {
  if [[ "$*" == '-v git' && "${MISSING_GIT:-}" == 1 ]]; then return 1; fi
  builtin command "$@"
}
apt-get() {
  [[ "${APT_FAILURE:-}" != 1 ]] || return 1
  case " $* " in
    *' -s '*)
      case "${APT_PLAN:-}" in
        upgrade) printf '%s\n' 'Inst dependency [1.0] (2.0 Debian:stable [amd64])' ;;
        remove) printf '%s\n' 'Remv dependency [1.0]' ;;
        stable) printf '%s\n' 'Inst git (1.0 Debian:stable [amd64])' ;;
        drift)
          if [[ -e "$APT_DOWNLOADED" ]]; then printf '%s\n' 'Inst another (1.0 Debian:stable [amd64])'; fi ;;
      esac ;;
    *' --download-only '*) : > "$APT_DOWNLOADED" ;;
    *' --no-download '*) : > "$APT_APPLIED" ;;
  esac
}
export -f curl command apt-get

if [[ $# -eq 1 ]]; then
  export BOOTSTRAP_FIXTURE_ARCHIVE="$1"
  manifest=$(tar -xOzf "$1" --wildcards '*/RELEASE-MANIFEST.json')
  version=$(jq -er .version <<< "$manifest")
  commit=$(jq -er .commit <<< "$manifest")
  if [[ "$1" == *-trixie-amd64.tar.gz || "$1" == *-bookworm-amd64.tar.gz ]]; then
    other=bookworm
    if [[ "$1" == *-bookworm-amd64.tar.gz ]]; then other=trixie; fi
    url="https://releases.example.test/nexvary-cx-$version-$other-amd64.tar.gz"
    generated "$1"
    assert_rejected 'different Debian suite' env BLOCK_NETWORK=1 bash "$fixture/bootstrap"
    [[ ! -e /usr/local/bin/nexvary ]]
    url="https://releases.example.test/${1##*/}"
  else
    url="https://releases.example.test/nexvary-cx-$version.tar.gz"
  fi
  generated "$1"
  bash "$fixture/bootstrap"
  env BLOCK_NETWORK=1 bash "$fixture/bootstrap"
  nexvary install --help | grep -F 'install --domain=FQDN'
  nexvary --dry-run --for=install --domain=pbx.example.test |
    grep -Fx 'dry_run=validated operation=install'
  printf '%s\n' 'The exact release archive passed bootstrap and wrapper verification.'
  exit
fi

assert_rejected 'Unbuilt bootstrap' bash "$repo/installer/nexvary-bootstrap.sh"
printf -v false_digest '%064d' 1
assert_rejected 'Invalid fixed release' bash "$repo/installer/generate-bootstrap.sh" "$version" master "$false_digest" "$url"
archive
export BOOTSTRAP_FIXTURE_ARCHIVE="$fixture/bundle.tar.gz"
generated "$BOOTSTRAP_FIXTURE_ARCHIVE" "$false_digest"
assert_rejected 'Archive SHA-256 differs' bash "$fixture/bootstrap"
generated "$BOOTSTRAP_FIXTURE_ARCHIVE"
assert_rejected 'Archive download failed' env BLOCK_NETWORK=1 bash "$fixture/bootstrap"
assert_rejected 'signed Debian APT metadata failed' env MISSING_GIT=1 APT_FAILURE=1 bash "$fixture/bootstrap"
export APT_DOWNLOADED="$fixture/apt-downloaded" APT_APPLIED="$fixture/apt-applied"
for apt_plan in upgrade remove; do
  assert_rejected 'would upgrade or remove an existing package' \
    env MISSING_GIT=1 APT_PLAN="$apt_plan" bash "$fixture/bootstrap"
  [[ ! -e "$APT_DOWNLOADED" && ! -e "$APT_APPLIED" ]]
done
assert_rejected 'package plan changed after download' \
  env MISSING_GIT=1 APT_PLAN=drift bash "$fixture/bootstrap"
[[ -e "$APT_DOWNLOADED" && ! -e "$APT_APPLIED" ]]
[[ ! -e /usr/local/bin/nexvary ]]

printf '%040d\n' 2 > "$tree/installer/RELEASE"
archive
generated "$BOOTSTRAP_FIXTURE_ARCHIVE"
assert_rejected 'Release manifest, revision or file checksum' bash "$fixture/bootstrap"
printf '%s\n' "$commit" > "$tree/installer/RELEASE"
cp "$tree/RELEASE-MANIFEST.json" "$fixture/good.json"
jq '.version="1.0.0-other"' "$fixture/good.json" > "$tree/RELEASE-MANIFEST.json"
archive
generated "$BOOTSTRAP_FIXTURE_ARCHIVE"
assert_rejected 'Release manifest, revision or file checksum' bash "$fixture/bootstrap"
cp "$fixture/good.json" "$tree/RELEASE-MANIFEST.json"
archive
printf 'unlisted\n' > "$tree/unlisted"
tar -C "$fixture" -czf "$BOOTSTRAP_FIXTURE_ARCHIVE" "${tree##*/}"
generated "$BOOTSTRAP_FIXTURE_ARCHIVE"
assert_rejected 'Release manifest, revision or file checksum' bash "$fixture/bootstrap"
rm -- "$tree/unlisted"
archive
generated "$BOOTSTRAP_FIXTURE_ARCHIVE"

(
  exec 8>>/opt/nexvary/bootstrap/lock
  flock -n 8
  assert_rejected 'Another bootstrap is active' bash "$fixture/bootstrap"
)
rm -- "$APT_DOWNLOADED"
env MISSING_GIT=1 APT_PLAN=stable bash "$fixture/bootstrap"
[[ -e "$APT_DOWNLOADED" && -e "$APT_APPLIED" ]]
env BLOCK_NETWORK=1 bash "$fixture/bootstrap"
nexvary install --help | grep -F 'install --domain=FQDN'
nexvary install --help | grep -Fx 'wrapper_path=/usr/sbin:/usr/bin:/sbin:/bin:/usr/local/bin'
assert_rejected 'Unknown, repeated or invalid option' nexvary install --unknown=value
active_digest=$(sha256sum < "$BOOTSTRAP_FIXTURE_ARCHIVE")
active_release="/opt/nexvary/bootstrap/$commit-${active_digest%% *}"
printf 'tampered\n' >> "$active_release/install-cx.sh"
assert_rejected 'Cached release verification failed' bash "$fixture/bootstrap"
printf '%s\n' 'Pinned bootstrap generation, integrity, prerequisites, locking and wrapper passed.'
