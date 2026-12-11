#!/usr/bin/env bash
# Debian / Ubuntu package installation adapter

set -euo pipefail

# ── APT helpers ───────────────────────────────────────────────────────────────

_apt() {
  DEBIAN_FRONTEND=noninteractive apt-get -y -q -o Acquire::Retries=2 -o Acquire::http::Timeout=15 -o Acquire::https::Timeout=15 "$@"
}

nx_apt_update() {
  nx_spinner_start "Updating package lists…"
  _apt -o APT::Update::Error-Mode=any update 2>&1 | nx_log_passthrough || { nx_spinner_stop; nx_fatal "apt-get update failed"; }
  nx_spinner_stop
  nx_ok "Package lists updated"
}

# ── Add Sury PHP repository (Debian & Ubuntu) ──────────────────────────────────

nx_add_sury_php() {
  if [[ -f /etc/apt/sources.list.d/sury-php.list ]]; then
    nx_ok "Sury PHP repository already configured"
    return
  fi

  nx_info "Refreshing package lists…"
  nx_apt_update

  nx_info "Adding Sury PHP 8.3 repository…"
  _apt install -y ca-certificates apt-transport-https lsb-release gnupg curl

  local keyring='/usr/share/keyrings/sury-php.gpg'
  local staged
  staged=$(mktemp "${keyring}.XXXXXX")
  if ! curl --disable --fail --silent --location --proto '=https' --proto-redir '=https' \
    --retry 2 --connect-timeout 10 --max-time 60 https://packages.sury.org/php/apt.gpg |
    gpg --batch --yes --dearmor -o "$staged" || [[ ! -s "$staged" ]]; then
    rm -f -- "$staged"
    nx_fatal "Could not download and validate the Sury PHP archive key."
  fi
  chmod 644 "$staged"
  mv -Tf -- "$staged" "$keyring"

  local codename
  codename="$(. /etc/os-release; echo "${VERSION_CODENAME:-$(lsb_release -cs)}")"

  printf 'deb [signed-by=%s] https://packages.sury.org/php/ %s main\n' \
    "$keyring" "$codename" > /etc/apt/sources.list.d/sury-php.list

  nx_apt_update
  nx_ok "Sury PHP repository added"
}

# ── Install PHP 8.3 + extensions ──────────────────────────────────────────────

nx_install_php_debian() {
  nx_step "Installing PHP 8.3 and required extensions"
  if [[ "${NX_OS_ID:-}" == 'ubuntu' && "${NX_OS_VERSION:-}" == '24.04' ]]; then
    # Ubuntu Noble already packages PHP 8.3 and its extensions.
    nx_apt_update
    _apt install -y ca-certificates curl gnupg
  else
    nx_add_sury_php
  fi

  local packages=(
    php8.3-cli php8.3-fpm
    php8.3-pgsql php8.3-redis
    php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip
    php8.3-bcmath php8.3-intl php8.3-gd php8.3-sockets
    php8.3-opcache
  )

  nx_spinner_start "Installing PHP packages…"
  if [[ -n "${NX_CLEAN_DATABASE:-}" ]]; then
    local -a missing=()
    local package
    for package in "${packages[@]}"; do
      if [[ "$(dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null || true)" != installed ]]; then
        missing+=("$package")
      fi
    done
    if (( ${#missing[@]} )); then _apt install -y --no-upgrade "${missing[@]}" 2>&1 | nx_log_passthrough; fi
  else
    _apt install -y "${packages[@]}" 2>&1 | nx_log_passthrough
  fi
  nx_spinner_stop
  nx_ok "PHP $(php8.3 -r 'echo PHP_VERSION;') installed"

  # Pin to php8.3 as the system default
  if [[ -z "${NX_CLEAN_DATABASE:-}" ]]; then
    update-alternatives --set php /usr/bin/php8.3 2>/dev/null || true
  elif [[ "$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null)" != 8.3 ]]; then
    nx_fatal "Clean installation requires the compatible PHP 8.3 CLI without changing a shared PHP default."
  fi
}

# ── Install PostgreSQL 16 ─────────────────────────────────────────────────────

nx_install_postgresql_debian() {
  nx_step "Installing PostgreSQL 16"

  if [[ -n "${NX_CLEAN_DATABASE:-}" &&
        "$(dpkg-query -W -f='${db:Status-Status}' postgresql-16 2>/dev/null || true)" == installed ]]; then
    pg_isready -q || nx_fatal "The existing PostgreSQL service must be ready."
    nx_ok "PostgreSQL 16 is available"
    return
  fi

  if [[ -z "${NX_FRESH_DIR:-}" ]]; then
    if ! [[ -f /etc/apt/sources.list.d/pgdg.list ]]; then
      local keyring='/usr/share/keyrings/postgresql-keyring.gpg'
      local pending_keyring
      pending_keyring=$(mktemp "${keyring}.XXXXXX") || return 1
      if ! curl --fail --silent --show-error --location --retry 2 --connect-timeout 10 \
        https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --batch --yes --dearmor -o "$pending_keyring" \
        || [[ ! -s "$pending_keyring" ]]; then
        rm -f -- "$pending_keyring"
        nx_fatal "Could not download and validate the PostgreSQL archive key. Recheck HTTPS connectivity before retrying."
        return 1
      fi
      chmod 0644 "$pending_keyring" && mv -f -- "$pending_keyring" "$keyring" || return 1

      local codename
      codename="$(. /etc/os-release; echo "${VERSION_CODENAME:-$(lsb_release -cs)}")"
      printf 'deb [signed-by=%s] https://apt.postgresql.org/pub/repos/apt %s-pgdg main\n' \
        "$keyring" "$codename" > /etc/apt/sources.list.d/pgdg.list

      nx_apt_update
    fi

    nx_spinner_start "Installing PostgreSQL 16…"
    _apt install -y postgresql-16 2>&1 | nx_log_passthrough
    nx_spinner_stop

  elif [[ "$(dpkg-query -W -f='${db:Status-Status}' postgresql-16 2>/dev/null)" != installed ]]; then
    nx_fatal "PostgreSQL 16 was not installed by the Debian package plan."
  fi

  local clusters port
  clusters=$(pg_lsclusters --no-header) || nx_fatal "Could not inspect PostgreSQL clusters."
  port=$(awk '$1 == 16 && $2 == "main" {print $3}' <<< "$clusters")
  if [[ -z "$port" && -n "${NX_FRESH_DIR:-}" ]]; then
    if awk '$3 == 5432 {found=1} END {exit !found}' <<< "$clusters"; then
      nx_fatal "A different PostgreSQL cluster already reserves port 5432. Review it before creating the native cluster."
    fi
    pg_createcluster --port 5432 16 main 2>&1 | nx_log_passthrough
    port=5432
  fi
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    [[ "$port" == 5432 ]] || nx_fatal "The PostgreSQL 16 main cluster must use port 5432."
    systemctl enable postgresql --now
    systemctl start postgresql@16-main.service
  elif systemctl is-system-running --quiet 2>/dev/null; then
    systemctl enable postgresql --now
  else
    if ! pg_isready -q -h 127.0.0.1 -p 5432; then
      pg_ctlcluster 16 main start 2>&1 | nx_log_passthrough
    fi
    sleep 2
    if ! pg_isready -h 127.0.0.1 -p 5432 &>/dev/null; then
      nx_warn "PostgreSQL not ready after pg_ctlcluster start"
    fi
  fi
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    nx_base_postgres_check
    local pg_conf=/etc/postgresql/16/main/postgresql.conf
    local pg_conf_backup="$NX_FRESH_DIR/postgresql.conf.before"
    [[ -f "$pg_conf" && ! -L "$pg_conf" ]] || nx_fatal 'The Debian PostgreSQL configuration file is missing or unsafe.'
    if [[ ! -e "$pg_conf_backup" && ! -L "$pg_conf_backup" ]]; then
      install -o root -g root -m 0600 -- "$pg_conf" "$pg_conf_backup"
    fi
    [[ -f "$pg_conf_backup" && ! -L "$pg_conf_backup" &&
       "$(stat -c '%u:%g:%a' -- "$pg_conf_backup")" == 0:0:600 ]] ||
      nx_fatal 'The local PostgreSQL configuration recovery copy is unsafe.'
    if ! nx_base_pg_local_only; then
      pg_conftool 16 main set listen_addresses '127.0.0.1,::1' ||
        nx_fatal 'Could not restrict PostgreSQL to loopback.'
      systemctl restart postgresql@16-main.service ||
        nx_fatal 'Could not restart PostgreSQL with the local-only configuration.'
      nx_base_pg_local_only || nx_fatal 'PostgreSQL is not confined to its verified loopback listeners.'
    fi
  fi
  nx_ok "PostgreSQL 16 installed and started"
}

# ── Install Redis 7 ──────────────────────────────────────────────────────────

nx_install_redis_debian() {
  nx_step "Installing Redis 7"

  if [[ "$(dpkg-query -W -f='${db:Status-Status}' redis-server 2>/dev/null)" == installed ]] \
      && command -v redis-cli >/dev/null; then
    nx_ok "Redis already installed"
    if [[ -n "${NX_FRESH_DIR:-}" ]]; then
      systemctl enable redis-server --now
    elif systemctl is-system-running --quiet 2>/dev/null; then
      systemctl enable redis-server --now || true
    else
      redis-server --daemonize yes 2>/dev/null || true
    fi
    return
  fi

  nx_spinner_start "Installing Redis…"
  _apt install -y redis-server redis-tools 2>&1 | nx_log_passthrough
  nx_spinner_stop

  # Limit Redis to loopback. Keep protected mode enabled.
  local redis_conf='/etc/redis/redis.conf'
  if [[ -f "$redis_conf" ]]; then
    sed -i 's/^bind .*/bind 127.0.0.1 -::1/' "$redis_conf"
  fi

  if [[ -n "${NX_FRESH_DIR:-}" ]] || systemctl is-system-running --quiet 2>/dev/null; then
    systemctl enable redis-server --now
  else
    redis-server --daemonize yes 2>/dev/null || true
  fi
  nx_ok "Redis installed and started"
}

# ── Install Nginx ─────────────────────────────────────────────────────────────

nx_install_nginx_debian() {
  nx_step "Installing Nginx"

  nx_spinner_start "Installing Nginx…"
  if [[ -n "${NX_CLEAN_DATABASE:-}" ]]; then
    if [[ "$(dpkg-query -W -f='${db:Status-Status}' nginx 2>/dev/null || true)" != installed ]]; then
      _apt install -y --no-upgrade nginx 2>&1 | nx_log_passthrough
    fi
  else
    _apt install -y nginx 2>&1 | nx_log_passthrough
  fi
  nx_spinner_stop

  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    systemctl enable nginx --now
  else
    systemctl enable nginx
  fi
  nx_ok "Nginx $(nginx -v 2>&1 | awk -F'/' '{print $2}') installed"
}

# ── Install Certbot ───────────────────────────────────────────────────────────

nx_install_certbot_debian() {
  if [[ "${NX_HTTPS:-}" != 'certbot' ]]; then return; fi
  nx_step "Installing Certbot for Let's Encrypt"
  _apt install -y certbot python3-certbot-nginx 2>&1 | nx_log_passthrough
  nx_ok "Certbot installed"
}

# ── Install Node.js 22 (for asset build) ─────────────────────────────────────

nx_install_node_debian() {
  if command -v node &>/dev/null; then
    local nver; nver="$(node --version | tr -d 'v')"
    local nmaj="${nver%%.*}"
    if [[ "$nmaj" -ge 20 ]]; then
      nx_ok "Node.js $nver already installed"
      return
    fi
  fi

  nx_step "Installing Node.js 22 LTS"
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash - 2>&1 | nx_log_passthrough
  _apt install -y nodejs 2>&1 | nx_log_passthrough
  nx_ok "Node.js $(node --version) installed"
}

# ── Install Composer ──────────────────────────────────────────────────────────

nx_install_composer_debian() {
  if command -v composer &>/dev/null; then
    nx_ok "Composer $(composer --version --no-ansi 2>/dev/null | awk '{print $3}') already installed"
    return
  fi

  nx_step "Installing Composer"
  local tmp; tmp="$(mktemp)"
  curl -sSL https://getcomposer.org/installer -o "$tmp"
  EXPECTED_CHECKSUM="$(curl -sSL https://composer.github.io/installer.sig)"
  ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384','$tmp');")"
  if [[ "$EXPECTED_CHECKSUM" != "$ACTUAL_CHECKSUM" ]]; then
    rm -f "$tmp"
    nx_fatal "Composer installer checksum verification failed"
  fi
  php "$tmp" --install-dir=/usr/local/bin --filename=composer --quiet
  rm -f "$tmp"
  nx_ok "Composer $(composer --version --no-ansi 2>/dev/null | awk '{print $3}') installed"
}

# ── Log passthrough (suppress verbose package output except on error) ─────────

nx_log_passthrough() {
  if [[ "${NX_VERBOSE:-}" == '1' ]]; then
    cat
  else
    cat > /dev/null
  fi
}
