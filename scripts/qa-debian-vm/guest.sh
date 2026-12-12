#!/bin/bash
set -euo pipefail
umask 077
cd /root/lab
phase=$1 major=$2 profile=$3 commit=$4
domain=pbx.nexvary.test
[[ "$(hostname)" == cx-isolated && "$EUID" == 0 && "$(< /proc/1/comm)" == systemd ]]
[[ "$(dpkg --print-architecture)" == amd64 && "$(nproc)" == 2 && "$(< /etc/debian_version)" == "$major".* ]]
echo "Debian $(cat /etc/debian_version) amd64 systemd $(nproc) vCPUs"
grep '^MemTotal:' /proc/meminfo
df -Pk / | tail -1
if [[ "$phase" == verify ]]; then
  for _ in {1..40}; do
    if nexvary --verify > status 2>&1; then
      grep -E '^[a-zA-Z0-9._-]+=(active|running|available|ok)$' status
      python3 probe.py verify "$profile"
      exit 0
    fi
    sleep 3
  done
  grep -E '^[a-zA-Z0-9._-]+=(unavailable[a-z_]*|missing)$' status || true
  exit 1
fi
prepare() (
  [[ ! -e /opt/nexvary && ! -e /var/lib/nexvary-installer ]]
  export DEBIAN_FRONTEND=noninteractive
  if ! command -v curl >/dev/null || ! command -v openssl >/dev/null; then
    apt-get -q update >/dev/null
    apt-get -y --no-install-recommends install ca-certificates openssl curl >/dev/null
  fi
  echo "127.0.0.1 $domain" >> /etc/hosts
  cert=/etc/letsencrypt/live/$domain
  mkdir -p "$cert"
  openssl req -x509 -newkey rsa:2048 -nodes -days 3 -subj '/CN=Ephemeral CX test CA' \
    -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' -addext 'keyUsage=critical,keyCertSign,cRLSign' \
    -keyout ca.key -out /usr/local/share/ca-certificates/cx-lab.crt 2>/dev/null
  openssl req -newkey rsa:2048 -nodes -subj "/CN=$domain" -keyout "$cert/privkey.pem" -out server.csr 2>/dev/null
  printf 'subjectAltName=DNS:%s\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\n' "$domain" > extensions
  openssl x509 -req -in server.csr -CA /usr/local/share/ca-certificates/cx-lab.crt -CAkey ca.key \
    -CAcreateserial -days 2 -extfile extensions -out "$cert/fullchain.pem"
  update-ca-certificates >/dev/null
  openssl verify -x509_strict -purpose sslserver -verify_hostname "$domain" "$cert/fullchain.pem"
  if [[ "$profile" == debian-base ]]; then
    echo 'Preparing baseline before the timed run'
    tar -xzf www/*.tar.gz --strip-components=1 "nexvary-cx-1.0.0-rc.${commit:0:7}/installer"
    source installer/lib/ui.sh
    source installer/lib/freeswitch.sh
    source installer/lib/fresh-apt.sh
    source /etc/os-release
    export NX_OS_CODENAME NX_PREFLIGHT_DIR
    NX_OS_CODENAME=$VERSION_CODENAME
    NX_PREFLIGHT_DIR=$(mktemp -d)
    nx_native_prepare_apt > baseline.log
    nx_native_apt -q -y --no-install-recommends --no-remove install nginx postgresql-16 \
      redis-server php8.3-fpm php8.3-redis php8.3-pgsql >> baseline.log
    if [[ "$phase" == certbot ]]; then
      nx_native_apt -q -y --no-install-recommends --no-remove install certbot >> baseline.log
    fi
    systemctl start postgresql@16-main nginx php8.3-fpm redis-server
    curl -fsSL --retry 3 https://getcomposer.org/download/2.11.2/composer.phar -o composer.phar
    echo 'dd158c0afd41d15fac89e1b4e47b5d42911fe316c3687cd5edac98319b25d028  composer.phar' | sha256sum -c --strict
    install -m 0755 composer.phar /usr/local/bin/composer
  fi
  python3 probe.py serve > /dev/null 2>&1 &
  server=$!
  trap 'kill "$server" 2>/dev/null || true' EXIT
  sleep 1
  cut -d. -f1 /proc/uptime > started
  start=$SECONDS
  curl --disable -fsS --proto '=https' "https://$domain/bootstrap.sh" -o bootstrap.sh
  printf '%s  bootstrap.sh\n' "$(cut -d' ' -f1 bootstrap.sha256)" | sha256sum -c --strict
  bash bootstrap.sh
  echo "bootstrap_seconds=$((SECONDS - start))"
  kill "$server"
  wait "$server" || true
  trap - EXIT
)
case "$phase" in
  prepare) prepare; exit 0 ;;
  install|resume) prepare ;;
  certbot) prepare; bash pebble.sh start ;;
  reconnect|completed) [[ "$profile" == debian-base && -s started ]] ;;
  *) exit 2 ;;
esac
if ! python3 -u probe.py "$phase" "$profile"; then
  if grep -qF 'The package plan would upgrade or remove' /run/nexvary/fresh/output; then
    # Recompute the failed plan independently. Only expose package/version fields.
    (
      root=/opt/nexvary/bootstrap
      bundles=("$root"/"$commit"-*/installer)
      [[ ${#bundles[@]} == 1 ]]
      source "${bundles[0]}/lib/ui.sh"
      if ! declare -F nx_native_apt >/dev/null; then source "${bundles[0]}/lib/fresh-apt.sh"; fi
      if ! declare -F nx_fs_download_verified >/dev/null; then source "${bundles[0]}/lib/freeswitch.sh"; fi
      source /etc/os-release
      export NX_OS_CODENAME=$VERSION_CODENAME NX_HTTPS=existing-cert NX_PREFLIGHT_DIR
      NX_PREFLIGHT_DIR=$(mktemp -d)
      nx_native_prepare_apt > diagnostic-apt.log
      mapfile -t packages < <(nx_native_package_plan)
      nx_native_apt -s --no-upgrade --no-install-recommends --no-remove install "${packages[@]}" |
        awk '/^(Remv|Purg) / || /^Inst [^ ]+ \[/ {print "blocked_plan", $1, $2, $3, $4}'
    )
  fi
  exit 1
fi
elapsed=$(( $(cut -d. -f1 /proc/uptime) - $(cat started) ))
echo "total_seconds=$elapsed transport=guest_loopback_https packages=internet scenario=$phase"
test "$(< /etc/nexvary/installed_revision)" == "$commit"
if [[ "$phase" == certbot ]]; then bash pebble.sh renew; fi
bash bootstrap.sh
python3 probe.py repeat "$profile"
