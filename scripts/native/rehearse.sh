#!/bin/bash
# Produce a test-only suite-specific installer for offline verification, never a release.
set -euo pipefail
umask 022
cd "$(dirname "$0")/../.."
source installer/lib/native-packages.sh
commit=$(git rev-parse HEAD)
suite=$1
version=1.0.0-rc.${commit:0:7}
base="nexvary-cx-$version"
out=$(mktemp -d)
trap 'rm -rf -- "$out"' EXIT
tree="$out/$base"
nx_verify_packages packages test-public.pem "$commit" "$suite"
mkdir -p "$tree/installer/native" rehearsal
git archive "$commit" install-cx.sh INSTALL-NEXVARY.sh UPDATE-NEXVARY.sh installer | tar -xf - -C "$tree"
while read -r file; do
  cp "packages/$file" "packages/$file.sig" "$tree/installer/native/"
done <<< "MANIFEST
$(nx_package_files "$commit" "$suite")"
cp test-public.pem "$tree/installer/native-public.pem"
sha256sum < test-public.pem > "$tree/installer/native-key.sha256"
printf '%s\n' "$commit" > "$tree/installer/RELEASE"
printf '%s\n' 'INTERNAL TEST KEY. DO NOT PUBLISH.' > "$tree/TEST-ONLY"
jq -n --arg version "$version" --arg commit "$commit" --arg tree "$(git rev-parse 'HEAD^{tree}')" \
  --arg suite "$suite" '{version:$version,commit:$commit,tree:$tree,suite:$suite,
    artifact:"native-installer-rehearsal",application_source:"fetch-pinned-commit",
    release_marker:"installer/RELEASE",checksums:"SHA256SUMS"}' > "$tree/RELEASE-MANIFEST.json"
nx_verify_native_bundle "$tree/installer" "$commit" "$suite"
(cd "$tree" && export LC_ALL=C && find . -type f ! -path './SHA256SUMS' -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS)
archive="$base-$suite-amd64.tar.gz"
bootstrap="bootstrap-$version-$suite-amd64.sh"
tar -C "$out" -czf "rehearsal/$archive" "$base"
test "$(stat -c %s "rehearsal/$archive")" -le 134217728
(cd rehearsal && sha256sum "$archive" | tee "$archive.sha256")
read -r digest _ < "rehearsal/$archive.sha256"
bash "$tree/installer/generate-bootstrap.sh" "$version" "$commit" "$digest" \
  "https://pbx.nexvary.test/$archive" > "rehearsal/$bootstrap"
(cd rehearsal && sha256sum "$bootstrap" | tee "$bootstrap.sha256")
