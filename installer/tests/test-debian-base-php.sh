#!/bin/bash
# Exercise the real dpkg database on an isolated host with php8.3-redis installed.
set -euo pipefail
[[ "$EUID" == 0 && "${NX_DISPOSABLE_DEBIAN_GUEST:-}" == yes ]]
installer=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
# shellcheck source=installer/lib/debian-base.sh
source "$installer/lib/debian-base.sh"

base=/etc/php/8.3
for module in igbinary redis; do
  nx_base_packaged_file "$base/mods-available/$module.ini" "php8.3-$module"
done
nx_base_php_modules
printf 'PASS stock Redis and igbinary conffiles and FPM priorities\n'

# Test negative cases on a private copy, keeping the live FPM files untouched.
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
cp -a -- "$base" "$fixture/php"
unshare --mount --propagation private bash -seu -o pipefail "$installer" "$fixture/php" <<'GUEST'
source "$1/lib/debian-base.sh"
mount --bind "$2" /etc/php/8.3
cd /etc/php/8.3
reject() {
  if nx_base_php_modules; then
    printf 'Unexpected admission of %s\n' "$1" >&2
    exit 1
  fi
  printf 'PASS rejected %s\n' "$1"
}
nx_base_php_modules
for module in igbinary redis; do
  file="mods-available/$module.ini"
  cp -p "$file" backup
  printf '\n; synthetic customization\n' >> "$file"
  reject "modified $module.ini"
  mv backup "$file"
done
chmod g+w mods-available/redis.ini
reject 'writable redis.ini'
chmod g-w mods-available/redis.ini
mv fpm/conf.d/25-redis.ini fpm/conf.d/20-redis.ini
reject 'incorrect Redis priority'
mv fpm/conf.d/20-redis.ini fpm/conf.d/25-redis.ini
nx_base_php_modules
GUEST
