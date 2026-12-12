#!/bin/bash
# Produce the app-only archive in a clean CI checkout with locked production dependencies.
set -euo pipefail
[[ $# == 2 && "$1" =~ ^[0-9a-f]{40}$ && "$1" == "$(git rev-parse HEAD)" ]]
git diff --quiet HEAD --
[[ -s vendor/autoload.php && -s public/build/manifest.json && ! -e vendor/auth.json ]]
mkdir -p "$2"
out=$(realpath -e "$2")
[[ ! -e "$out/release.tar.gz" && ! -e "$out/native-app-v1" ]]
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
root="$work/nexvary-panel"
mkdir -p "$root/app" "$root/installer/lib"
git archive "$1" | tar -xf - -C "$root/app"
cp -a vendor "$root/app/"
cp -a public/build "$root/app/public/"
cp installer/lib/{ui,app,operations,panel-fax}.sh "$root/installer/lib/"
cp installer/native-panel-apply.sh "$root/INSTALL-NEXVARY.sh"
printf '%s\n' "$1" > "$root/installer/RELEASE"
cp "$root/installer/RELEASE" "$root/app/.nexvary-version"
echo v1 > "$root/installer/NATIVE-APP"
cd "$root"
[[ -z $(find . ! -type d ! -type f -print -quit) ]]
find . -type f ! -path ./SHA256SUMS -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS
tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -czf "$out/release.tar.gz" -C "$work" nexvary-panel
cp installer/RELEASE "$out/native-app-v1"
sha256sum "$out/release.tar.gz"
