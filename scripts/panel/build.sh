#!/bin/bash
# Produce the app-only archive in a clean CI checkout with locked production dependencies.
set -euo pipefail
profile=${3:-native}
if [[ $profile == native ]]; then bash scripts/panel/test-migrations.sh; fi
[[ $# -ge 2 && $# -le 3 && "$profile" =~ ^(native|managed)$ && "$1" =~ ^[0-9a-f]{40}$ && "$1" == "$(git rev-parse HEAD)" ]]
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
# Only include a timestamp and hash for the production lock file checked by Composer.
# Never ship Composer configuration, credentials or raw audit responses.
if [[ $profile == native ]]; then
  composer audit --locked --no-dev --no-interaction --no-plugins --no-scripts
  sha256sum composer.lock | cut -d' ' -f1 > "$root/app/.nexvary-php-audit"
  git show -s --format=%ct "$1" >> "$root/app/.nexvary-php-audit"
fi
cp -a public/build "$root/app/public/"
if [[ $profile == managed ]]; then
  cp installer/{managed-update,legacy-clean}.py "$root/installer/"
  echo v1 > "$root/installer/MANAGED-APP"
  printf '#!/bin/sh\nexit 64\n' > "$root/INSTALL-NEXVARY.sh"
else
  cp installer/lib/{ui,app,operations,panel-fax}.sh "$root/installer/lib/"
  cp installer/native-panel-apply.sh "$root/INSTALL-NEXVARY.sh"
  echo v1 > "$root/installer/NATIVE-APP"
fi
printf '%s\n' "$1" > "$root/installer/RELEASE"
cp "$root/installer/RELEASE" "$root/app/.nexvary-version"
cd "$root"
[[ -z $(find . ! -type d ! -type f -print -quit) ]]
find . -type f ! -path ./SHA256SUMS -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS
tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -czf "$out/release.tar.gz" -C "$work" nexvary-panel
if [[ $profile == native ]]; then cp installer/RELEASE "$out/native-app-v1"; fi
sha256sum "$out/release.tar.gz"
if [[ $profile == native && ( ${GITHUB_REF_NAME:-} == feature/pbx-core-production-12 || ${GITHUB_REF_NAME:-} == feature/cx-update-13 || ${GITHUB_REF_NAME:-} == feature/cx-update-14 || ${GITHUB_REF_NAME:-} == feature/cx-update-15 || ${GITHUB_REF_NAME:-} == feature/cx-update-17 || ${GITHUB_REF_NAME:-} == feature/cx-update-16 ) ]]; then
  bash "$GITHUB_WORKSPACE/scripts/panel/native-manifest.sh" "$out" "$1"
fi
