#!/usr/bin/env bash
# Laravel application deployment module

set -euo pipefail

readonly NX_APP_USER='nexvary'
readonly NX_APP_DIR='/var/www/nexvary-cx'
readonly NX_REPO_URL='https://github.com/nexvary/NEXVARY-CX-Cloud.git'

# File written after the final installer checks to record
# the exact commit SHA that is running on this host.
readonly NX_INSTALLED_REVISION_FILE='/etc/nexvary/installed_revision'

# ── Create application system user ───────────────────────────────────────────

nx_create_app_user() {
  if id "$NX_APP_USER" &>/dev/null; then
    nx_ok "System user '$NX_APP_USER' already exists"
    return
  fi

  nx_step "Creating application system user"
  useradd --system --user-group --home-dir /var/lib/nexvary --create-home \
    --shell /sbin/nologin --comment 'NEXVARY CX Cloud' "$NX_APP_USER"
  nx_ok "User '$NX_APP_USER' created"
}

# ── Resolve the target commit SHA ─────────────────────────────────────────────
#
# Priority (highest to lowest):
#   1. NX_RELEASE_COMMIT  — set by the installer from the bundle's RELEASE file;
#                           this is the ONLY authoritative source when installing
#                           from a versioned bundle.
#   2. NX_INSTALL_REF     — a branch/tag passed via --ref= (unbundled installs).
#
# A branch name is accepted for --ref but only NX_RELEASE_COMMIT guarantees
# that the installed source matches the tested bundle.

_nx_resolve_target_sha() {
  local commit_sha=''

  if [[ -n "${NX_RELEASE_COMMIT:-}" ]]; then
    # Validate it looks like a full 40-hex SHA
    if [[ ! "${NX_RELEASE_COMMIT}" =~ ^[0-9a-f]{40}$ ]]; then
      nx_fatal "NX_RELEASE_COMMIT '${NX_RELEASE_COMMIT}' is not a valid 40-character hex SHA"
    fi
    commit_sha="${NX_RELEASE_COMMIT}"
    nx_info "Bundle release commit: ${commit_sha}" >&2
    printf '%s' "${commit_sha}"
    return
  fi

  if [[ -n "${NX_INSTALL_REF:-}" ]]; then
    nx_warn "NX_INSTALL_REF='${NX_INSTALL_REF}' used (branch/tag, not a pinned SHA)."
    nx_warn "Install from a versioned bundle to guarantee reproducibility."
    printf '%s' "${NX_INSTALL_REF}"
    return
  fi

  nx_fatal "No target revision specified. Install from a versioned bundle or pass --ref=."
}

# ── Version-mismatch guard ────────────────────────────────────────────────────
#
# On an existing installation, compare the previously installed SHA against the
# target.  Refuse to proceed unless:
#   a) Target and installed are identical (reinstallation of the same revision).
#   b) The caller explicitly passes --upgrade-from=<installed-sha>, signalling
#      that they understand the transition and accept it.
#
# This prevents silent silent rollbacks or cross-version migrations.

nx_check_version_mismatch() {
  local target_ref="$1"

  [[ ! -f "${NX_INSTALLED_REVISION_FILE}" ]] && return   # fresh install

  local installed_sha
  installed_sha="$(cat "${NX_INSTALLED_REVISION_FILE}" | tr -d '[:space:]')"

  if [[ -z "$installed_sha" ]]; then
    nx_warn "Installed revision file is empty — treating as fresh install"
    return
  fi

  # If we have a pinned target SHA, do an exact SHA comparison.
  # If the target is a branch name, skip the guard (branch-based installs
  # never guarantee reproducibility anyway).
  if [[ ! "${target_ref}" =~ ^[0-9a-f]{40}$ ]]; then
    nx_warn "Target ref '${target_ref}' is a branch name — version-mismatch guard skipped"
    return
  fi

  if [[ "$installed_sha" == "$target_ref" ]]; then
    nx_ok "Reinstalling the current revision ${target_ref:0:12}"
    return 0
  fi

  # Mismatch: check whether the caller acknowledged this upgrade explicitly.
  local upgrade_from="${NX_UPGRADE_FROM:-}"
  if [[ -n "$upgrade_from" ]]; then
    if [[ "$upgrade_from" == "$installed_sha" ]]; then
      nx_info "Explicit upgrade: ${installed_sha:0:12} → ${target_ref:0:12}"
      return
    else
      nx_fatal "Version mismatch: installed=${installed_sha:0:12} but --upgrade-from=${upgrade_from:0:12} (expected them to match)"
    fi
  fi

  # No explicit upgrade flag — refuse.
  nx_fatal "$(cat <<MSG
Version mismatch detected.

  Installed : ${installed_sha}
  Target    : ${target_ref}

To upgrade, re-run the installer with:
  --upgrade-from=${installed_sha}

This flag confirms you have read the upgrade notes and accept the transition.
Only consecutive, documented upgrade paths are supported.
MSG
)"
}

# ── Deploy application code ───────────────────────────────────────────────────

# Emit only a fixed step name and status. Git and Composer output can contain credentials.
_nx_stage_step() {
  local step=$1 status
  shift
  "$@" || {
    status=$?
    nx_error "Application staging failed at $step (exit $status)."
    return "$status"
  }
}

nx_deploy_app() {
  local target_ref="$1" staged
  nx_step "Staging NEXVARY CX Cloud application"

  NX_APP_STAGE=$(mktemp -d -- "$(dirname -- "$NX_APP_DIR")/.nexvary-deploy.XXXXXX")
  staged="$NX_APP_STAGE/app"
  chmod 0711 -- "$NX_APP_STAGE"
  if ! _nx_stage_step source _nx_clone_app "$target_ref" "$staged" ||
    ! _nx_stage_step revision _nx_verify_app_checkout "$target_ref" "$staged" ||
    ! _nx_stage_step composer nx_composer_install "$staged" ||
    ! _nx_stage_step frontend nx_build_frontend "$staged"; then
    rm -rf -- "$NX_APP_STAGE"
    nx_fatal "Application staging stopped. The existing checkout and runtime data were left untouched."
  fi
  nx_set_permissions "$staged"
  chmod 0700 -- "$NX_APP_STAGE"

  if ! _nx_publish_staged_app "$staged"; then
    nx_fatal "Could not activate the staged application. Inspect the protected deployment at $NX_APP_STAGE."
  fi
  if [[ -d "$NX_APP_STAGE/previous" ]]; then
    nx_info "Previous application files retained until final verification: $NX_APP_STAGE/previous"
  fi
  nx_ok "Application code deployed to $NX_APP_DIR"
}

_nx_clone_app() {
  local target_ref="$1" staged="$2"
  nx_info "Cloning from $NX_REPO_URL …"
  if [[ "$target_ref" =~ ^[0-9a-f]{40}$ ]]; then
    git init --quiet "$staged" 2>&1 | nx_log_passthrough || return $?
    git -C "$staged" remote add origin "$NX_REPO_URL" 2>&1 | nx_log_passthrough || return $?
    git -C "$staged" fetch --depth=1 origin "$target_ref" --quiet 2>&1 | nx_log_passthrough || return $?
    git -C "$staged" checkout --detach FETCH_HEAD --quiet 2>&1 | nx_log_passthrough || return $?
  else
    git clone --depth=1 --branch "$target_ref" "$NX_REPO_URL" "$staged" --quiet \
      2>&1 | nx_log_passthrough || return $?
  fi
  chown -R "${NX_APP_USER}:${NX_APP_USER}" "$staged"
}

_nx_verify_app_checkout() {
  local target_ref="$1" staged="$2"
  if ! NX_DEPLOYED_COMMIT="$(git -c "safe.directory=$staged" -C "$staged" rev-parse --verify HEAD 2>/dev/null)"; then
    nx_error "Could not verify the staged Git revision."
    return 1
  fi
  if [[ "$target_ref" =~ ^[0-9a-f]{40}$ && "$NX_DEPLOYED_COMMIT" != "$target_ref" ]]; then
    nx_error "Staged SHA ${NX_DEPLOYED_COMMIT} does not match expected ${target_ref}."
    return 1
  fi
}

_nx_publish_staged_app() {
  local staged="$1" previous="$NX_APP_STAGE/previous" preserved_storage=no
  if [[ -d "$NX_APP_DIR" ]]; then
    if [[ -e "$NX_APP_DIR/.env" || -L "$NX_APP_DIR/.env" ]]; then
      [[ -f "$NX_APP_DIR/.env" && ! -L "$NX_APP_DIR/.env" ]] || return 1
      install -m 0640 -o root -g "$NX_APP_USER" -- "$NX_APP_DIR/.env" "$staged/.env" || return 1
    fi
    if [[ -L "$NX_APP_DIR/public/storage" && ! -e "$staged/public/storage" && ! -L "$staged/public/storage" ]]; then
      cp -a -- "$NX_APP_DIR/public/storage" "$staged/public/storage" || return 1
    fi
    mv -T -- "$NX_APP_DIR" "$previous" || return 1
    if [[ -e "$previous/storage" || -L "$previous/storage" ]]; then
      if ! mv -T -- "$staged/storage" "$NX_APP_STAGE/empty-storage" ||
        ! mv -T -- "$previous/storage" "$staged/storage"; then
        mv -T -- "$previous" "$NX_APP_DIR"
        return 1
      fi
      preserved_storage=yes
    fi
  fi
  if ! mv -T -- "$staged" "$NX_APP_DIR"; then
    if [[ "$preserved_storage" == yes ]]; then
      mv -T -- "$staged/storage" "$previous/storage" || return 1
    fi
    if [[ -d "$previous" ]]; then
      mv -T -- "$previous" "$NX_APP_DIR"
    fi
    return 1
  fi
}

nx_finalize_app_deploy() {
  if ! rm -rf -- "${NX_APP_STAGE:?No staged deployment}"; then
    nx_warn "Could not remove the protected deployment workspace: $NX_APP_STAGE"
  fi
}

# ── Record installed revision ─────────────────────────────────────────────────

nx_record_installed_sha() {
  local directory temporary
  directory="$(dirname -- "$NX_INSTALLED_REVISION_FILE")"
  mkdir -p -- "$directory"
  temporary="$(mktemp -- "${NX_INSTALLED_REVISION_FILE}.XXXXXX")"
  if ! printf '%s\n' "${NX_DEPLOYED_COMMIT:?Application was not deployed}" > "$temporary" ||
     ! chmod 644 -- "$temporary" ||
     ! mv -T -- "$temporary" "$NX_INSTALLED_REVISION_FILE"; then
    rm -f -- "$temporary"
    nx_fatal "Could not record the installed revision."
  fi
  nx_ok "Installed revision recorded: ${NX_DEPLOYED_COMMIT}"
}

# ── Install PHP dependencies ──────────────────────────────────────────────────

nx_composer_install() {
  local app_dir="$1" status
  nx_step "Installing PHP dependencies (Composer)"

  local -a runner=(composer)
  if [[ "${NX_FRESH_PROFILE:-}" == debian-base ]]; then
    # Expose the pinned PHAR in the root-owned staging parent, outside the app checkout.
    local phar="${NX_APP_STAGE:?}/composer.phar"
    install -m 0644 "${NX_FRESH_DIR:?}/composer.phar" "$phar" || return 1
    printf '%s  %s\n' "${NX_FRESH_COMPOSER_SHA256:?}" "$phar" | sha256sum --check --strict --status ||
      { nx_error 'Staged Composer failed verification.'; return 1; }
    runner=(/usr/bin/php8.3 "$phar")
  fi
  nx_spinner_start "Running composer install…"
  sudo -u "$NX_APP_USER" "${runner[@]}" install \
    --no-interaction --prefer-dist --optimize-autoloader --no-dev \
    --working-dir="$app_dir" --quiet 2>&1 | nx_log_passthrough || { status=$?; nx_spinner_stop; return "$status"; }
  nx_spinner_stop
  nx_ok "PHP dependencies installed"
}

# ── Build frontend assets ─────────────────────────────────────────────────────

nx_build_frontend() {
  local app_dir="$1"
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    nx_step "Installing verified production frontend"
    nx_native_frontend "$app_dir" "$INSTALLER_DIR" "$NX_RELEASE_COMMIT" "$NX_OS_CODENAME" || return 1
    return 0
  fi
  nx_step "Building frontend assets (Vite)"

  nx_spinner_start "Running npm ci…"
  sudo -u "$NX_APP_USER" bash -c 'cd "$1" && npm ci --quiet' _ "$app_dir" \
    2>&1 | nx_log_passthrough || { nx_spinner_stop; return 1; }
  nx_spinner_stop

  nx_spinner_start "Running npm run build…"
  sudo -u "$NX_APP_USER" bash -c 'cd "$1" && npm run build' _ "$app_dir" \
    2>&1 | nx_log_passthrough || { nx_spinner_stop; return 1; }
  nx_spinner_stop

  nx_ok "Frontend assets built"
}

# ── Generate application environment ─────────────────────────────────────────

nx_generate_env() {
  nx_step "Generating application environment"

  local env_file="${NX_APP_DIR}/.env"

  if [[ -f "$env_file" ]]; then
    nx_info ".env already exists — preserving existing configuration"
    return
  fi

  # Read FreeSWITCH credentials if present
  local fs_host='127.0.0.1' fs_port='8021' fs_password=''
  local fs_dir='/etc/freeswitch' manage_tenants='false'
  if [[ -f /etc/nexvary/freeswitch.conf ]]; then
    # shellcheck source=/dev/null
    source /etc/nexvary/freeswitch.conf 2>/dev/null || true
    fs_host="${FREESWITCH_HOST:-127.0.0.1}"
    fs_port="${FREESWITCH_ESL_PORT:-8021}"
    fs_password="${FREESWITCH_ESL_PASSWORD:-}"
    fs_dir="${FREESWITCH_CONF_DIR:-/etc/freeswitch}"
    manage_tenants="${FREESWITCH_MANAGE_TENANT_XML:-false}"
  fi

  local app_key; app_key="base64:$(openssl rand -base64 32)"
  local setup_token='' native_owner_setup=false
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    native_owner_setup=true
  else
    setup_token="$(openssl rand -hex 32)"
  fi

  local pending_env
  pending_env=$(mktemp "$NX_APP_DIR/.env.XXXXXX")
  cat > "$pending_env" <<EOF
APP_NAME="NEXVARY CX Cloud"
APP_ENV=production
APP_KEY=${app_key}
APP_DEBUG=false
APP_URL=http://${NX_DOMAIN:-localhost}

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=nexvary_cx
DB_USERNAME=nexvary_cx
DB_PASSWORD=

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=

QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
CACHE_STORE=redis

FREESWITCH_HOST=${fs_host}
FREESWITCH_CONF_DIR=${fs_dir}
FREESWITCH_MANAGE_TENANT_XML=${manage_tenants}
FREESWITCH_ESL_PORT=${fs_port}
FREESWITCH_ESL_PASSWORD=${fs_password}

NEXVARY_INSTALL_SECRET=${setup_token}
NEXVARY_NATIVE_OWNER_SETUP=${native_owner_setup}

MAIL_MAILER=log
EOF
  if [[ -n "${NX_FRESH_DIR:-}" && "$manage_tenants" == true ]]; then
    if [[ -n "${NX_FRESH_SMTP_HOST:-}" ]]; then
      nx_op_domain "$NX_FRESH_SMTP_HOST" || nx_fatal 'Invalid SMTP host.'
      printf 'NEXVARY_SMTP_ADMIN_HOSTS=%s\n' "$NX_FRESH_SMTP_HOST" >> "$pending_env"
    fi
    cat >> "$pending_env" <<'FAX'
FREESWITCH_FAX_DIR=/var/lib/nexvary-fax
NEXVARY_FAX_PDF_BINARY=/usr/bin/tiff2pdf
NEXVARY_FAX_PDF_RENDERER=/usr/bin/gs
NEXVARY_FAX_OUTBOX_ENABLED=true
NEXVARY_FAX_EMAIL_ENABLED=true
NEXVARY_FAX_EXTERNAL_ENABLED=false
FAX
  fi
  chmod 600 "$pending_env"
  chown "${NX_APP_USER}:${NX_APP_USER}" "$pending_env"
  mv -Tf -- "$pending_env" "$env_file"

  if [[ -n "$setup_token" ]]; then
    printf '%s' "$setup_token" > /etc/nexvary/setup_token
    chmod 600 /etc/nexvary/setup_token
  fi

  nx_ok "Application environment generated"
  nx_warn "Database and Redis passwords must be set before the browser wizard runs."
}

# Existing installations retain the same credential across retries and upgrades.
nx_ensure_cdr_secret() {
  local env_file="${NX_APP_DIR}/.env"
  if ! grep -Eq '^NEXVARY_CDR_SECRET=.+$' "$env_file"; then
    sed -i '/^NEXVARY_CDR_SECRET=$/d' "$env_file"
    printf '\nNEXVARY_CDR_SECRET=%s\n' "$(openssl rand -hex 32)" >> "$env_file"
  fi
}

# ── Create PostgreSQL database and user ───────────────────────────────────────

nx_configure_postgresql() {
  nx_step "Configuring PostgreSQL database"

  local db_user="${NX_CLEAN_DATABASE:-nexvary_cx}"
  [[ "$db_user" =~ ^nexvary_cx(_clean_[a-z0-9_]{1,30})?$ ]] || nx_fatal "Unexpected CX database name."
  local db_name="$db_user"
  local creds_file='/etc/nexvary/database.conf'
  local db_pass='' fresh_password='' pending
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    if [[ -e "$NX_FRESH_DIR/database-password" || -L "$NX_FRESH_DIR/database-password" ]]; then
      [[ -f "$NX_FRESH_DIR/database-password" && ! -L "$NX_FRESH_DIR/database-password" ]] ||
        nx_fatal "Invalid fresh-install database recovery record."
      fresh_password=$(<"$NX_FRESH_DIR/database-password")
      [[ "$fresh_password" =~ ^[0-9a-f]{48}$ ]] || nx_fatal "Invalid fresh-install database recovery record."
    fi
  fi

  local role_exists database_owner pending_split=false
  if ! role_exists=$(sudo -u postgres psql --no-psqlrc -v ON_ERROR_STOP=1 -d postgres -tAc \
       "SELECT 1 FROM pg_roles WHERE rolname='${db_user}'") ||
     ! database_owner=$(sudo -u postgres psql --no-psqlrc -v ON_ERROR_STOP=1 -d postgres -tAc \
       "SELECT pg_get_userbyid(datdba) FROM pg_database WHERE datname='${db_name}'"); then
    nx_fatal "Could not inspect the PostgreSQL role and database."
  fi
  if [[ -n "${NX_CLEAN_DATABASE:-}" && ( -n "$role_exists" || -n "$database_owner" ) ]]; then
    nx_fatal "The clean installation database or role already exists."
  fi
  if [[ -n "$database_owner" && "$database_owner" != "$db_user" && "$database_owner" != "${db_user}_owner" ]]; then
    nx_fatal "PostgreSQL database '$db_name' belongs to another role. Resolve ownership before installation."
  fi

  if [[ -n "$role_exists" ]]; then
    [[ $(sudo -u postgres psql -XwAt -d postgres -v ON_ERROR_STOP=1 -c \
      "SELECT 1 FROM pg_roles r WHERE rolname='$db_user' AND NOT
        (rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls)
        AND NOT EXISTS (SELECT FROM pg_auth_members WHERE member=r.oid OR roleid=r.oid)") == 1 ]] ||
      nx_fatal "Unexpected database role attributes or memberships."
    if [[ "$database_owner" == "${db_user}_owner" ]]; then
      [[ $(sudo -u postgres psql -XwAt -d postgres -c \
        "SELECT 1 FROM pg_roles WHERE rolname='$database_owner' AND NOT rolcanlogin AND NOT rolsuper
         AND EXISTS (SELECT FROM pg_roles WHERE rolname='${db_user}_migrate' AND NOT rolsuper)") == 1 ]] ||
        nx_fatal "Unrecognized separated database owner."
      if [[ $(sudo -u postgres psql -XwAt -d postgres -c \
        "SELECT 1 FROM pg_roles WHERE rolname='$db_user' AND NOT rolcanlogin
         AND pg_has_role('${db_user}_migrate','$database_owner','MEMBER')") == 1 ]]; then
        pending_split=true
      fi
    fi
  fi
  if [[ -n "${NX_FRESH_DIR:-}" && -z "$fresh_password" ]]; then
    [[ -z "$role_exists$database_owner" ]] ||
      nx_fatal "The intended database or role already exists. Review ownership before proceeding."
    fresh_password=$(openssl rand -hex 24)
    pending=$(mktemp "$NX_FRESH_DIR/.database-password.XXXXXX")
    printf '%s\n' "$fresh_password" > "$pending"
    mv -Tf -- "$pending" "$NX_FRESH_DIR/database-password"
  fi

  if [[ -z "$role_exists" ]]; then
    db_pass="${fresh_password:-$(openssl rand -hex 24)}"
    printf "CREATE USER %s WITH PASSWORD '%s';\n" "$db_user" "$db_pass" |
      sudo -u postgres psql --no-psqlrc -v ON_ERROR_STOP=1 -d postgres >/dev/null 2>&1 ||
      nx_fatal "Could not create the PostgreSQL role."
    nx_ok "PostgreSQL user '$db_user' created"
  fi

  if [[ -n "$fresh_password" && -n "$role_exists" ]]; then
    local auth_db="${database_owner:+$db_name}"
    [[ $pending_split == true ]] || PGPASSWORD="$fresh_password" psql -w -h 127.0.0.1 -U "$db_user" -d "${auth_db:-postgres}" -c '\q' \
      >/dev/null 2>&1 || nx_fatal "The existing PostgreSQL role does not match the fresh-install recovery record."
    db_pass="$fresh_password"
  fi

  # Creation can be interrupted after the role is committed.
  if [[ -z "$database_owner" ]]; then
    sudo -u postgres psql --no-psqlrc -v ON_ERROR_STOP=1 -d postgres \
      -c "CREATE DATABASE ${db_name} OWNER ${db_user} ENCODING 'UTF8' LC_COLLATE 'C.UTF-8' LC_CTYPE 'C.UTF-8' TEMPLATE template0;"
    nx_ok "PostgreSQL database '$db_name' created"
  fi

  if [[ -n "$role_exists" && -z "$fresh_password" ]]; then
    # ── Existing role: recover or rotate credentials ──────────────────────────
    # db_pass starts empty.  Generating a random value here (before checking
    # the credentials file) was the original bug: if the file was missing,
    # db_pass was non-empty so the [[ -z ]] guard never triggered and
    # ALTER USER was never called, writing an unrecognized password to .env.

    # Never read pg_shadow.passwd — it stores an opaque hash verifier (md5 or
    # scram-sha-256), not plaintext; writing that hash to DB_PASSWORD breaks
    # Laravel authentication.
    if [[ -f "$creds_file" ]]; then
      db_pass="$(grep '^DB_PASSWORD=' "$creds_file" 2>/dev/null \
        | cut -d'=' -f2- | tr -d '[:space:]' || echo '')"
    fi

    # Validate the recovered password actually authenticates before trusting it.
    # A stale or corrupt credentials file must trigger rotation, not a silent
    # write of a password that does not match what PostgreSQL holds.
    if [[ -n "$db_pass" && $pending_split == false ]]; then
      if ! PGPASSWORD="$db_pass" psql -h 127.0.0.1 -U "${db_user}" -d "${db_name}" -c '\q' 2>/dev/null; then
        nx_warn "Stored credentials in ${creds_file} failed authentication — rotating password"
        db_pass=''
      fi
    fi

    if [[ -z "$db_pass" ]]; then
      # Credentials unavailable or invalid.  Rotate the password on the
      # existing role; the database and its data are preserved.
      db_pass="$(openssl rand -hex 24)"
      printf "ALTER USER %s WITH PASSWORD '%s';\n" "$db_user" "$db_pass" |
        sudo -u postgres psql -v ON_ERROR_STOP=1 >/dev/null 2>&1 ||
        nx_fatal "Could not recover PostgreSQL credentials."
      nx_info "PostgreSQL password rotated for existing role '${db_user}'"
    fi

    if [[ -n "$database_owner" ]]; then
      nx_ok "PostgreSQL database '$db_name' already exists"
    fi
  fi

  # Update .env with the confirmed credentials.
  local env_file="${NX_APP_DIR}/.env"
  if [[ -f "$env_file" ]]; then
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${db_pass}|" "$env_file"
    sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${db_user}|" "$env_file"
    sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${db_name}|" "$env_file"
  fi

  # Persist credentials.
  printf 'DB_HOST=127.0.0.1\nDB_PORT=5432\nDB_DATABASE=%s\nDB_USERNAME=%s\nDB_PASSWORD=%s\n' \
    "$db_name" "$db_user" "$db_pass" > "$creds_file"
  chmod 640 "$creds_file"
  chown "root:${NX_APP_USER}" "$creds_file" 2>/dev/null || true

  if [[ $pending_split == true ]]; then
    nx_warn "Interrupted migration. Keep services stopped until the migration and runtime authentication checks pass."
    return 0
  fi
  # Final authentication proof — catches any mismatch before the caller proceeds.
  if ! PGPASSWORD="${db_pass}" psql -h 127.0.0.1 -U "${db_user}" -d "${db_name}" -c '\q' 2>/dev/null; then
    nx_fatal "PostgreSQL authentication test failed for user '${db_user}' — check /etc/nexvary/database.conf"
  fi
  nx_ok "PostgreSQL credentials verified"
}

# ── Configure Redis password ───────────────────────────────────────────────────

nx_redis_accepts_password() {
  # Explicit AUTH proves the credential. With an unprotected server, redis-cli
  # can fail implicit AUTH on stderr and still print PONG on stdout.
  local response
  response=$(printf '%s' "$1" | env -u REDISCLI_AUTH redis-cli --raw -x AUTH 2>/dev/null) &&
    [[ "$response" == OK ]]
}

nx_configure_redis() {
  nx_step "Configuring Redis password"

  local redis_pass; redis_pass="$(openssl rand -hex 24)"
  local redis_conf='/etc/redis/redis.conf'
  if [[ ! -f "$redis_conf" ]]; then redis_conf='/etc/redis.conf'; fi

  if [[ -f "$redis_conf" ]]; then
    if grep -q '^requirepass ' "$redis_conf"; then
      redis_pass="$(grep '^requirepass ' "$redis_conf" | awk '{print $2}')"
      nx_info "Redis already has a password configured"
    else
      if [[ -n "${NX_FRESH_DIR:-}" ]]; then
        cp -p -- "$redis_conf" "$NX_FRESH_DIR/redis.conf.before"
      fi
      echo "requirepass $redis_pass" >> "$redis_conf"
      if [[ -z "${NX_FRESH_DIR:-}" ]]; then
        systemctl restart redis-server 2>/dev/null || systemctl restart redis 2>/dev/null || true
      fi
    fi
  fi

  if [[ -n "${NX_FRESH_DIR:-}" ]] && ! nx_redis_accepts_password "$redis_pass"; then
    systemctl restart redis-server
    nx_redis_accepts_password "$redis_pass" ||
      nx_fatal "Redis did not accept the configured credentials."
  fi

  # Update .env
  local env_file="${NX_APP_DIR}/.env"
  if [[ -f "$env_file" ]]; then
    sed -i "s|^REDIS_PASSWORD=.*|REDIS_PASSWORD=${redis_pass}|" "$env_file"
  fi

  # Save credentials
  printf 'REDIS_HOST=127.0.0.1\nREDIS_PORT=6379\nREDIS_PASSWORD=%s\n' \
    "$redis_pass" > /etc/nexvary/redis.conf
  chmod 640 /etc/nexvary/redis.conf

  nx_ok "Redis password configured"
}

# ── Storage permissions ───────────────────────────────────────────────────────

nx_set_permissions() {
  local app_dir="${1:-$NX_APP_DIR}"
  nx_step "Setting file permissions"

  mkdir -p \
    "${app_dir}/storage/app/public" \
    "${app_dir}/storage/framework/sessions" \
    "${app_dir}/storage/framework/views" \
    "${app_dir}/storage/framework/cache/data" \
    "${app_dir}/storage/logs" \
    "${app_dir}/bootstrap/cache"

  # Keep protected source readable by PHP-FPM regardless of the installer's umask.
  chown -R "root:${NX_APP_USER}" "${app_dir}"
  chmod -R g+rX,g-w,o-rwx "${app_dir}"

  local dir
  for dir in "${app_dir}/storage" "${app_dir}/bootstrap/cache"; do
    chown -R "${NX_APP_USER}:${NX_APP_USER}" "$dir"
    chmod -R u+rwX,go-rwx "$dir"
  done

  # Nginx workers need to traverse the application directory and read public assets.
  chmod o+x "${app_dir}"
  chmod -R o+rX "${app_dir}/public"

  # .env must be root:app_user 640
  if [[ -f "${app_dir}/.env" ]]; then
    chown "root:${NX_APP_USER}" "${app_dir}/.env"
    chmod 640 "${app_dir}/.env"
  fi

  nx_ok "Permissions set"
}

# ── Run migrations ────────────────────────────────────────────────────────────

nx_run_migrations() {
  nx_step "Running database migrations"

  local backup_dir="${NX_PRE_UPGRADE_BACKUP:-}"

  nx_spinner_start "Running migrations..."
  local exit_code=0
  bash "${NX_APP_DIR}/installer/database/native.sh" php migrate 2>&1 | nx_log_passthrough || exit_code=$?
  nx_spinner_stop

  if [[ $exit_code -ne 0 ]]; then
    nx_error "Database migration failed (exit ${exit_code})"
    if [[ -n "${backup_dir:-}" && -d "$backup_dir" ]]; then
      nx_warn "Pre-migration backup: ${backup_dir}"
      nx_warn "Restore configuration from this snapshot after checking migration state."
      if [[ -s "${backup_dir}/database.dump" ]]; then
        nx_warn "Verify SHA256SUMS and restore database.dump into an isolated database before changing the live database."
      fi
    fi
    nx_fatal "Database migration failed. Review its state before retrying the same operation."
  fi

  nx_ok "Database migrations completed"
}

nx_recover_install() {
  local backup_root="${1:-/var/backups/nexvary}" backups
  [[ -d "$backup_root" ]] || return 0
  backups="$(find "$backup_root" -maxdepth 1 -name 'pre-upgrade-*' -type d | sort -r | sed -n '1,3p')" || return 1
  [[ -z "$backups" ]] && return 0
  nx_warn "Found pre-upgrade backup(s) from a previous run:"
  while IFS= read -r d; do nx_warn "  ${d}"; done <<< "$backups"
  nx_info "To restore: source ${INSTALLER_LIB}/detect.sh && nx_rollback_config"
}

# ── Artisan cache ─────────────────────────────────────────────────────────────

nx_cache_app() {
  nx_step "Caching configuration and routes"

  sudo -u "$NX_APP_USER" php "${NX_APP_DIR}/artisan" config:cache --no-interaction 2>&1 | nx_log_passthrough
  sudo -u "$NX_APP_USER" php "${NX_APP_DIR}/artisan" route:cache --no-interaction  2>&1 | nx_log_passthrough
  sudo -u "$NX_APP_USER" php "${NX_APP_DIR}/artisan" view:cache --no-interaction   2>&1 | nx_log_passthrough
  bash "${NX_APP_DIR}/installer/database/native.sh" php runtime || nx_fatal "Cached database role verification failed."
  nx_ok "Application caches warmed"
}
