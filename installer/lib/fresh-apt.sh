#!/bin/bash
# Fresh Debian installs use the same isolated APT plan for admission and installation.
# shellcheck source=installer/lib/native-runtime.sh
source "$(dirname -- "${BASH_SOURCE[0]}")/native-runtime.sh"
readonly NX_FRESH_COMPOSER_VERSION=2.11.4
readonly NX_FRESH_COMPOSER_SHA256=564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de

nx_native_apt() {
  local apt_root="$NX_PREFLIGHT_DIR/apt"
  LC_ALL=C DEBIAN_FRONTEND=noninteractive apt-get \
    -o "Dir::Etc::sourcelist=$apt_root/debian.list" -o Dir::Etc::sourceparts=- \
    -o "Dir::State::lists=$apt_root/lists" -o "Dir::Cache::archives=$apt_root/archives" \
    -o APT::Get::List-Cleanup=0 -o Acquire::Retries=2 -o Acquire::https::Timeout=25 "$@"
}

nx_native_prepare_apt() {
  local apt_root="$NX_PREFLIGHT_DIR/apt" codename="$NX_OS_CODENAME"
  [[ "$codename" == bookworm || "$codename" == trixie ]] || nx_fatal 'Unsupported Debian package suite.'
  install -d -m 0755 "$apt_root" "$apt_root/lists" "$apt_root/archives"
  chmod 0711 "$NX_PREFLIGHT_DIR"
  nx_fs_download_verified https://packages.sury.org/php/apt.gpg \
    b486fd5488185c4c46467960fa69c53d5085fec492cf76b9eaf3db33561c9d7c "$apt_root/sury.gpg" ||
    nx_fatal 'The Sury archive key could not be fetched or its pinned SHA-256 changed.'
  nx_fs_download_verified https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    0144068502a1eddd2a0280ede10ef607d1ec592ce819940991203941564e8e76 "$apt_root/pgdg.asc" ||
    nx_fatal 'The PostgreSQL archive key could not be fetched or its pinned SHA-256 changed.'
  chmod 0644 "$apt_root/"{sury.gpg,pgdg.asc}
  cat > "$apt_root/debian.list" <<SOURCES
deb [arch=amd64 signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian $codename main
deb [arch=amd64 signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian $codename-updates main
deb [arch=amd64 signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian-security $codename-security main
deb [arch=amd64 signed-by=$apt_root/sury.gpg] https://packages.sury.org/php/ $codename main
deb [arch=amd64 signed-by=$apt_root/pgdg.asc] https://apt.postgresql.org/pub/repos/apt $codename-pgdg main
SOURCES
  chmod 0644 "$apt_root/debian.list"
  nx_native_apt -q -o APT::Update::Error-Mode=any update ||
    nx_fatal 'Debian APT metadata could not be verified. Check the clock, CA trust, network and archive keys.'
}

nx_native_package_plan() {
  local -a packages=(git openssl unzip sudo ca-certificates curl iproute2 acl
    php8.3-cli php8.3-fpm php8.3-pgsql php8.3-redis php8.3-mbstring php8.3-xml
    php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd php8.3-sockets php8.3-opcache
    postgresql-16 redis-server redis-tools nginx ghostscript libtiff-tools)
  if [[ "$NX_HTTPS" == certbot ]]; then packages+=(certbot); fi
  printf '%s\n' "${packages[@]}"
  nx_runtime_packages "$NX_OS_CODENAME"
}

nx_native_preflight_packages() {
  local -a packages
  mapfile -t packages < <(nx_native_package_plan)
  nx_native_prepare_apt
  nx_native_check_apt_plan "$NX_PREFLIGHT_DIR/apt-plan" "${packages[@]}"
  nx_native_apt -y -q --download-only --no-upgrade --no-install-recommends --no-remove install "${packages[@]}" ||
    nx_fatal 'Unable to download the full Debian package plan. No application packages have been changed.'
  nx_native_verify_downloads "$NX_PREFLIGHT_DIR/apt-plan"
  nx_fs_download_verified "https://getcomposer.org/download/$NX_FRESH_COMPOSER_VERSION/composer.phar" \
    "$NX_FRESH_COMPOSER_SHA256" "$NX_PREFLIGHT_DIR/composer.phar" ||
    nx_fatal 'The pinned Composer release could not be downloaded or verified.'
}

# PHP 8.3 from Sury requires PCRE2 >= 10.47. Only consider the exact two
# transitions observed on the pinned Debian images, never a general upgrade.
nx_native_pcre2_transition() {
  local plan=$1 mode=$2 from target digest changes file
  case "$NX_OS_CODENAME" in
    trixie)
      from=10.46-1~deb13u3
      target=10.49-1+debsuryorg13.1+1
      digest=d173a99968f7a9c9bc44285a4c0b274fe65cabbd2ff6dd65ce82d39067f804b3 ;;
    bookworm)
      from=10.42-1+deb12u2
      target=10.49-1+debsuryorg12.1+1
      digest=ff01b9fd650c08c40d48e06c32de72ea7de6ed78a14ab408b0c51a5139a05497 ;;
    *) return 1 ;;
  esac
  changes=$(grep -E '^((Remv|Purg) |Inst [^ ]+ \[)' "$plan") || return 1
  [[ "$changes" != *$'\n'* && "$changes" == "Inst libpcre2-8-0 [$from] ($target "* ]] || return 1
  [[ -z "${NX_FRESH_PROFILE:-}" ]] || return 1
  if [[ "${NX_FRESH_PCRE2:-}" != 10.49 ]]; then
    nx_fatal "PHP requires newer PCRE2. Review libpcre2-8-0 $from -> $target from Sury before explicitly selecting --pcre2=10.49."
  fi
  case "$mode" in
    plan) nx_info "Approved dependency: libpcre2-8-0 $from -> $target (SHA-256 $digest)" ;;
    downloaded)
      file="$NX_PREFLIGHT_DIR/apt/archives/libpcre2-8-0_${target}_amd64.deb"
      [[ -f "$file" && ! -L "$file" ]] &&
        printf '%s  %s\n' "$digest" "$file" | sha256sum --check --strict --status ||
        nx_fatal 'The downloaded PCRE2 package differs from the reviewed archive.' ;;
    *) return 1 ;;
  esac
}

nx_native_verify_downloads() {
  if grep -Eq '^Inst [^ ]+ \[' "$1"; then
    nx_native_pcre2_transition "$1" downloaded || nx_fatal 'Unapproved package change after download.'
  fi
}

nx_native_check_apt_plan() {
  local plan="$1"
  shift
  nx_native_apt -s --no-upgrade --no-install-recommends --no-remove install "$@" > "$plan" 2>&1 ||
    { tail -30 "$plan"; nx_fatal 'The signed Debian repositories cannot resolve the full package plan.'; }
  if grep -Eq '^((Remv|Purg) |Inst [^ ]+ \[)' "$plan"; then
    nx_native_pcre2_transition "$plan" plan || nx_fatal 'The package plan would upgrade or remove an existing package. Review it before installation.'
  fi
}

nx_native_install_composer() {
  local staged_composer
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    nx_base_local_composer || nx_fatal 'Local Composer changed after admission.'
    # Keep a verified private copy across checkpoints, including a reboot.
    staged_composer=$(mktemp "${NX_FRESH_DIR:?}/.composer.XXXXXX")
    install -m 0600 "$NX_PREFLIGHT_DIR/composer.phar" "$staged_composer"
    printf '%s  %s\n' "$NX_FRESH_COMPOSER_SHA256" "$staged_composer" | sha256sum --check --strict --status ||
      nx_fatal 'Composer checksum changed after preflight.'
    mv -Tf -- "$staged_composer" "$NX_FRESH_DIR/composer.phar"
    [[ ! -e /usr/local/bin/composer ]] || return 0
  fi
  staged_composer=$(mktemp /usr/local/bin/.nexvary-composer.XXXXXX)
  install -m 0755 "$NX_PREFLIGHT_DIR/composer.phar" "$staged_composer"
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    # Do not overwrite a file that appeared during the package transaction.
    ln -T -- "$staged_composer" /usr/local/bin/composer || nx_fatal 'Local Composer appeared during setup.'
    rm -- "$staged_composer"
  else
    mv -Tf -- "$staged_composer" /usr/local/bin/composer
  fi
}

nx_native_install_packages() {
  local -a packages
  mapfile -t packages < <(nx_native_package_plan)
  nx_native_check_apt_plan "$NX_PREFLIGHT_DIR/apt-apply-plan" "${packages[@]}"
  cmp -s <(awk '/^(Inst|Conf) /' "$NX_PREFLIGHT_DIR/apt-plan") \
    <(awk '/^(Inst|Conf) /' "$NX_PREFLIGHT_DIR/apt-apply-plan") ||
    nx_fatal 'The package plan changed after preflight. Retry after reviewing the host.'
  nx_native_verify_downloads "$NX_PREFLIGHT_DIR/apt-apply-plan"
  nx_native_apt -y -q --no-download --no-upgrade --no-install-recommends --no-remove install "${packages[@]}"
  nx_native_install_composer
  [[ "$(php -r 'echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION;')" == 8.3 ]] || nx_fatal 'The active PHP CLI does not match the Debian package plan.'
  nx_install_redis_debian
  systemctl enable nginx --now
}
