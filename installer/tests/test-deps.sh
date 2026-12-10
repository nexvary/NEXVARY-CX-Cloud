#!/usr/bin/env bash
# Installer dependency test — installs PHP, PostgreSQL, Redis
# Usage: bash test-deps.sh <debian>
# Supported adapters: debian (covers Debian 12, Debian 13, Ubuntu 24.04)
# CentOS/RHEL adapters have been removed (owner decision: not a supported platform)

set -euo pipefail

INSTALLER_LIB='/installer/lib'
ADAPTER="${1:?Adapter required: debian}"

# Minimal UI stubs
nx_warn()           { echo "WARN: $*" >&2; }
nx_error()          { echo "ERROR: $*" >&2; }
nx_fatal()          { echo "FATAL: $*" >&2; exit 1; }
nx_ok()             { echo "  ✓ $*"; }
nx_info()           { echo "  → $*"; }
nx_step()           { echo ""; echo "STEP: $*"; }
nx_section()        { echo ""; echo "═══ $* ═══"; }
nx_spinner_start()  { echo "  ... $*"; }
nx_spinner_stop()   { true; }
nx_log_passthrough(){ if [[ "${NX_VERBOSE:-}" == 1 ]]; then cat; else cat > /dev/null; fi; }
export -f nx_warn nx_error nx_fatal nx_ok nx_info nx_step nx_section
export -f nx_spinner_start nx_spinner_stop nx_log_passthrough

# Source detection to set NX_OS_VERSION
source "${INSTALLER_LIB}/detect.sh"
nx_detect_os || true

echo ""
echo "Platform: $NX_OS_ID $NX_OS_VERSION ($ADAPTER adapter)"
echo ""

case "$ADAPTER" in
  debian)
    source "${INSTALLER_LIB}/debian.sh"

    if [[ "$NX_OS_ID" == ubuntu && "$NX_OS_VERSION" == 24.04 && -r /run/host-ca-certificates.crt ]]; then
      # The disposable Ubuntu image lacks a CA bundle before the first APT install.
      # Use the runner trust store to reach its official archives over HTTPS.
      export CURL_CA_BUNDLE=/run/host-ca-certificates.crt
      printf 'Acquire::https::CAInfo "/run/host-ca-certificates.crt";\n' > /etc/apt/apt.conf.d/99nexvary-ci-ca
      sed -i -E 's@^URIs: http://(archive\.ubuntu\.com|security\.ubuntu\.com)/ubuntu/?$@URIs: https://\1/ubuntu/@' \
        /etc/apt/sources.list.d/ubuntu.sources
    fi

    echo "=== Installing PHP 8.3 ==="
    nx_install_php_debian
    php -v
    php -r 'exit(extension_loaded("pdo_pgsql") ? 0 : 1);'
    echo "  ✓ pdo_pgsql extension loaded"
    php -r 'exit(extension_loaded("redis") ? 0 : 1);'
    echo "  ✓ redis extension loaded"

    echo "=== Installing PostgreSQL 16 ==="
    nx_install_postgresql_debian
    pg_lsclusters 2>/dev/null || true
    # Verify postgres started
    pg_isready -h 127.0.0.1 -p 5432
    echo "  ✓ PostgreSQL accepting connections"

    echo "=== Installing Redis ==="
    nx_install_redis_debian
    test "$(redis-cli ping)" = PONG
    echo "  ✓ Redis responding to PING"

    source "${INSTALLER_LIB}/app.sh"
    probe_credential="$(openssl rand -hex 12)"
    if nx_redis_accepts_password "$probe_credential"; then
      nx_fatal "Redis accepted an AUTH probe before a password was configured."
    fi
    [[ "$(printf '%s' "$probe_credential" | redis-cli --raw -x CONFIG SET requirepass)" == OK ]]
    nx_redis_accepts_password "$probe_credential" ||
      nx_fatal "Redis rejected the configured AUTH probe."
    if nx_redis_accepts_password invalid-fixture-credential; then
      nx_fatal "Redis accepted an invalid credential."
    fi
    printf '%s' '' | env REDISCLI_AUTH="$probe_credential" redis-cli --raw -x CONFIG SET requirepass >/dev/null
    echo "  ✓ Redis explicit AUTH rejects an unprotected server and an invalid credential"
    ;;

  *)
    echo "Unknown adapter: $ADAPTER" >&2
    exit 1
    ;;
esac

echo ""
echo "PASS: Dependency installation completed on $NX_OS_ID $NX_OS_VERSION"
