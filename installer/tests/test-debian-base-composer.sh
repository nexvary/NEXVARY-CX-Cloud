#!/bin/bash
# Run in a disposable Debian lab with verified Composer 2.11.2 and 2.11.4 PHARs as arguments.
set -euo pipefail
[[ "$EUID" == 0 && "${NX_DISPOSABLE_DEBIAN_GUEST:-}" == yes && $# == 2 ]]
installer=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
unshare --mount --propagation private bash -seu -o pipefail "$installer" "$1" "$2" <<'GUEST'
# shellcheck disable=SC1090
for lib in ui app fresh fresh-apt; do source "$1/lib/$lib.sh"; done
mount -t tmpfs -o mode=0755 tmpfs /usr/local/bin
p=/usr/local/bin/composer
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
chmod 0711 "$fixture"
export NX_FRESH_PROFILE=debian-base
NX_FRESH_DIR="$fixture/state"
NX_APP_STAGE="$fixture/stage"
NX_PREFLIGHT_DIR="$fixture/preflight"
mkdir -m 0700 "$NX_FRESH_DIR" "$NX_PREFLIGHT_DIR"
mkdir -m 0711 "$NX_APP_STAGE"
install -m 0600 "$3" "$NX_PREFLIGHT_DIR/composer.phar"
nx_base_local_composer
nx_native_install_composer
cmp "$3" "$p"
nx_base_local_composer
install -m 0755 "$2" "$p"
before=$(stat -c '%i:%a:%u:%g:%y' "$p")
nx_base_local_composer
nx_native_install_composer
nx_native_install_composer
[[ "$before" == "$(stat -c '%i:%a:%u:%g:%y' "$p")" ]]
cmp "$2" "$p"
[[ "$(stat -c '%u:%g:%a' "$NX_FRESH_DIR/composer.phar")" == 0:0:600 ]]
cmp "$3" "$NX_FRESH_DIR/composer.phar"
echo 'PASS absent, pinned, preserved 2.11.2 and dependency retry'

# Use the Debian web user to avoid creating an account on the admission fixture.
sudo() {
  [[ "$1:$2:$3:$4" == "-u:$NX_APP_USER:/usr/bin/php8.3:$NX_APP_STAGE/composer.phar" ]] || return 1
  shift 2
  command sudo -u www-data env HOME="$app" COMPOSER_DISABLE_NETWORK=1 "$@"
}
nx_log_passthrough() { cat; }
app="$NX_APP_STAGE/app"
mkdir "$app"
echo '{"repositories":[{"packagist.org":false}],"autoload":{"classmap":["Proof.php"]},"scripts":{"post-autoload-dump":"Proof::run"}}' > "$app/composer.json"
echo '<?php class Proof { public static function run() {file_put_contents(__DIR__."/version", Composer\Composer::VERSION);} }' > "$app/Proof.php"
chown -R www-data:www-data "$app"
rm -r "$NX_PREFLIGHT_DIR"
nx_composer_install "$app"
[[ "$(cat "$app/version")" == "$NX_FRESH_COMPOSER_VERSION" ]]
echo "PASS offline dependency install used private Composer $(cat "$app/version")"
echo tamper >> "$NX_FRESH_DIR/composer.phar"
if nx_composer_install "$app"; then exit 1; fi
chmod g+w "$p"
if nx_base_local_composer; then exit 1; fi
chmod 0755 "$p"
chown www-data "$p"
if nx_base_local_composer; then exit 1; fi
chown root "$p"
ln "$p" "$p.extra"
if nx_base_local_composer; then exit 1; fi
rm "$p.extra"
echo tamper >> "$p"
if nx_base_local_composer; then exit 1; fi
ln -sf "$2" "$p"
if nx_base_local_composer; then exit 1; fi
echo 'PASS rejected altered private and local files, unsafe mode or owner, hardlink and symlink'
GUEST
