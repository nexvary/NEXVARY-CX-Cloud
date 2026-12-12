#!/bin/bash
# Non-root staging failures against a disposable previous checkout.
set -euo pipefail
lib=$(cd "$(dirname "$0")/../lib" && pwd)
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
source "$lib/ui.sh"
source "$lib/debian.sh"
# Use the real deployment functions with a private application path.
readonly NX_APP_DIR="$tmp/current"
sed '/^readonly NX_APP_DIR=/d' "$lib/app.sh" > "$tmp/app.sh"
source "$tmp/app.sh"
mkdir "$NX_APP_DIR"
echo original > "$NX_APP_DIR/previous"
export NX_VERBOSE=0 NX_FRESH_DIR="$tmp" NX_RELEASE_COMMIT=fixture NX_OS_CODENAME=trixie INSTALLER_DIR="$tmp"
nx_set_permissions() { exit 81; }
_nx_publish_staged_app() { exit 82; }
git() { echo 'private-git-output' >&2; return 128; }
sudo() { echo 'private-composer-output' >&2; return 23; }
check() {
  local label=$1 code=$2
  if (nx_deploy_app 0123456789012345678901234567890123456789) > "$tmp/captured" 2>&1; then exit 1; fi
  grep -Fq "Application staging failed at $label (exit $code)." "$tmp/captured"
  if grep -qE 'private-git-output|private-composer-output' "$tmp/captured"; then exit 1; fi
  [[ "$(cat "$NX_APP_DIR/previous")" == original ]]
  [[ -z "$(find "$tmp" -name '.nexvary-deploy.*' -print -quit)" ]]
}
check source 128
_nx_clone_app() { mkdir "$2"; }
_nx_verify_app_checkout() { return 12; }
check revision 12
_nx_verify_app_checkout() { return 0; }
check composer 23
nx_composer_install() { return 0; }
nx_native_frontend() { return 1; }
check frontend 1
echo 'PASS four staging failure labels, suppressed command output, cleanup and checkout preservation'
