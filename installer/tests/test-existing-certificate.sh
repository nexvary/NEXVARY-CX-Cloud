#!/usr/bin/env bash
# Run as root on a disposable Linux installation with Nginx and OpenSSL.
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
source "$root/lib/nginx.sh"
source "$root/lib/detect.sh"
nx_step() { printf '%s\n' "$*"; }
nx_ok() { printf '%s\n' "$*"; }
nx_error() { printf '%s\n' "$*" >&2; }
nx_fatal() { nx_error "$*"; exit 1; }
nx_log_passthrough() { cat; }

export NX_DOMAIN=existing-certificate.pbx.test
export NX_APP_DIR=/var/www/nexvary-certificate-fixture
cert_dir="/etc/letsencrypt/live/$NX_DOMAIN"
archive="/etc/letsencrypt/archive/$NX_DOMAIN"
config=/etc/nginx/conf.d/nexvary-cx.conf
[[ ! -e "$archive" && ! -e "$config" ]] || nx_fatal 'An empty, disposable test host is required.'

fixture_dir=$(mktemp -d)
trap 'rm -rf "$fixture_dir"' EXIT
mkdir -p "$cert_dir" "$archive" "$NX_APP_DIR/public"
printf 'certificate reuse fixture\n' > "$NX_APP_DIR/public/index.html"
printf 'APP_URL=http://%s\n' "$NX_DOMAIN" > "$NX_APP_DIR/.env"
openssl req -x509 -nodes -newkey rsa:2048 -days 2 -subj "/CN=$NX_DOMAIN" \
  -addext "subjectAltName=DNS:$NX_DOMAIN" -keyout "$archive/privkey1.pem" \
  -out "$archive/fullchain1.pem" 2>/dev/null
chmod 0600 "$archive/privkey1.pem"
ln -s "../../archive/$NX_DOMAIN/fullchain1.pem" "$cert_dir/fullchain.pem"
ln -s "../../archive/$NX_DOMAIN/privkey1.pem" "$cert_dir/privkey.pem"

nx_has_existing_certificate
# The container stage checks a real Nginx reload. Native acceptance uses systemd.
if [[ ${NX_TLS_CONTAINER_TEST:-0} == 1 ]]; then
  nginx
  systemctl() {
    [[ "$*" == 'reload nginx' ]] || return 1
    nginx -s reload
  }
else
  systemctl start nginx
fi

before=$(stat -Lc '%i %a %u' "$cert_dir/privkey.pem")
fingerprint=$(openssl x509 -in "$cert_dir/fullchain.pem" -noout -fingerprint -sha256)
nx_configure_nginx_https
cp "$config" "$fixture_dir/installed.conf"
nx_configure_nginx_https
cmp -s "$config" "$fixture_dir/installed.conf"
[[ "$(stat -Lc '%i %a %u' "$cert_dir/privkey.pem")" == "$before" ]]
[[ "$(openssl x509 -in "$cert_dir/fullchain.pem" -noout -fingerprint -sha256)" == "$fingerprint" ]]
grep -Fx "APP_URL=https://$NX_DOMAIN" "$NX_APP_DIR/.env"
# A successful systemd reload returns before the new workers necessarily accept requests.
expected_redirect="301 https://$NX_DOMAIN/"
for _ in {1..20}; do
  redirect=$(curl -fsS --max-time 2 -o /dev/null -w '%{http_code} %{redirect_url}' \
    --noproxy '*' --resolve "$NX_DOMAIN:80:127.0.0.1" "http://$NX_DOMAIN/" || true)
  [[ "$redirect" == "$expected_redirect" ]] && break
  sleep .25
done
[[ "$redirect" == "$expected_redirect" ]] || nx_fatal "Unexpected HTTP response: $redirect"
body=$(curl -fsS --retry 3 --retry-connrefused --noproxy '*' --cacert "$archive/fullchain1.pem" \
  --resolve "$NX_DOMAIN:443:127.0.0.1" "https://$NX_DOMAIN/index.html")
[[ "$body" == "certificate reuse fixture" ]]

tls_assets=$(nx_backup_nginx_tls_paths "$config")
mapfile -t tls_paths <<< "$tls_assets"
[[ "${#tls_paths[@]}" == 4 ]]
mkdir "$fixture_dir/restored"
tar -C / -cf "$fixture_dir/tls.tar" -- "${tls_paths[@]#/}"
tar -C "$fixture_dir/restored" -xf "$fixture_dir/tls.tar"
[[ "$(openssl x509 -in "$fixture_dir/restored$cert_dir/fullchain.pem" -noout -fingerprint -sha256)" == "$fingerprint" ]]
[[ "$(stat -Lc '%a' "$fixture_dir/restored$cert_dir/privkey.pem")" == 600 ]]
printf 'PASS: recovery archive retained the active TLS links and protected key targets.\n'

if [[ ${NX_TLS_CONTAINER_TEST:-0} != 1 ]]; then
  [[ "$(nx_nginx_fastcgi_upstream)" == unix:/* ]]
  printf '%s\n' '<?php echo "PHP via existing TLS";' > "$NX_APP_DIR/public/index.php"
  php_body=$(curl -fsS --noproxy '*' --cacert "$archive/fullchain1.pem" \
    --resolve "$NX_DOMAIN:443:127.0.0.1" "https://$NX_DOMAIN/")
  [[ "$php_body" == 'PHP via existing TLS' ]] || nx_fatal "Unexpected PHP response over TLS."
fi

chmod 0644 "$archive/privkey1.pem"
if (nx_configure_nginx_https); then nx_fatal 'An exposed private key was accepted.'; fi
chmod 0600 "$archive/privkey1.pem"
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$fixture_dir/wrong-key.pem" 2>/dev/null
chmod 0600 "$fixture_dir/wrong-key.pem"
ln -sfn "$fixture_dir/wrong-key.pem" "$cert_dir/privkey.pem"
if (nx_configure_nginx_https); then nx_fatal 'A mismatched private key was accepted.'; fi
if nx_backup_nginx_tls_paths "$config" >/dev/null; then nx_fatal 'A TLS target outside the supported paths was backed up.'; fi
ln -sfn "../../archive/$NX_DOMAIN/privkey1.pem" "$cert_dir/privkey.pem"
if nx_validate_existing_certificate other.pbx.test "$cert_dir/fullchain.pem" "$cert_dir/privkey.pem"; then
  nx_fatal 'A certificate for a different hostname was accepted.'
fi
rm "$cert_dir/privkey.pem"
nx_has_existing_certificate
if (nx_configure_nginx_https); then nx_fatal 'An incomplete certificate was accepted.'; fi
ln -s "../../archive/$NX_DOMAIN/privkey1.pem" "$cert_dir/privkey.pem"
cmp -s "$config" "$fixture_dir/installed.conf"
[[ "$(stat -Lc '%i %a %u' "$cert_dir/privkey.pem")" == "$before" ]]
printf 'PASS: certificate validation, idempotent reuse, HTTPS redirect and verified TLS response.\n'

nx_warn() { printf '%s\n' "$*"; }
export NX_DOMAIN=selfsigned.pbx.test
selfsigned_dir="/etc/ssl/nexvary/$NX_DOMAIN"
[[ ! -e "$selfsigned_dir" ]] || nx_fatal 'An empty, disposable test host is required.'
(umask 077; nx_configure_https_selfsigned)
[[ "$(stat -c %a "$selfsigned_dir/fullchain.pem")" == 644 ]]
[[ "$(stat -c %a "$selfsigned_dir/privkey.pem")" == 600 ]]
fingerprint=$(openssl x509 -in "$selfsigned_dir/fullchain.pem" -noout -fingerprint -sha256)
nx_configure_https_selfsigned
[[ "$(openssl x509 -in "$selfsigned_dir/fullchain.pem" -noout -fingerprint -sha256)" == "$fingerprint" ]]
grep -Fx "APP_URL=https://$NX_DOMAIN" "$NX_APP_DIR/.env"
for _ in {1..20}; do
  body=$(curl -fsS --max-time 2 --noproxy '*' --cacert "$selfsigned_dir/fullchain.pem" \
    --resolve "$NX_DOMAIN:443:127.0.0.1" "https://$NX_DOMAIN/index.html" 2>/dev/null || true)
  [[ "$body" == 'certificate reuse fixture' ]] && break
  sleep .25
done
[[ "$body" == 'certificate reuse fixture' ]] || nx_fatal 'The self-signed HTTPS site did not serve the test page.'
printf 'PASS: generated certificate, verified HTTPS hostname and stable certificate on rerun.\n'
