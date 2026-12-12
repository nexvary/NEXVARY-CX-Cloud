#!/bin/bash
# Private ACME validation on a disposable KVM guest. No live ACME endpoint.
set -euo pipefail
umask 077
[[ "$EUID" == 0 && "$(hostname)" == cx-isolated && "$PWD" == /root/lab &&
   "$(systemd-detect-virt)" =~ ^(kvm|qemu)$ && -x ./pebble ]]
domain=pbx.nexvary.test
live="/etc/letsencrypt/live/$domain"
server="https://$domain:14000/dir"
serial() {
  openssl s_client -connect 127.0.0.1:443 -servername "$domain" -verify_hostname "$domain" \
    -verify_return_error -CAfile /usr/local/share/ca-certificates/cx-pebble.crt </dev/null 2>/dev/null |
    openssl x509 -noout -serial
}
case "$1" in
  start)
    # Reuse the private download server's TLS identity for Pebble only.
    [[ -d "$live" && ! -e pebble-tls ]]
    mv "$live" pebble-tls
    printf '127.0.0.1 acme-v02.api.letsencrypt.org acme-staging-v02.api.letsencrypt.org\n' >> /etc/hosts
    [[ "$(getent ahostsv4 "$domain" | awk 'NR==1 {print $1}')" == 127.0.0.1 ]]
    cat > pebble.json <<'JSON'
{"pebble":{"listenAddress":"127.0.0.1:14000","managementListenAddress":"127.0.0.1:15000",
"certificate":"pebble-tls/fullchain.pem","privateKey":"pebble-tls/privkey.pem",
"httpPort":80,"tlsPort":443,"profiles":{"default":{"description":"lab","validityPeriod":7776000}}}}
JSON
    systemd-run --quiet --unit=cx-pebble --working-directory="$PWD" \
      --setenv=PEBBLE_VA_NOSLEEP=1 --setenv=PEBBLE_AUTHZREUSE=0 --setenv=PEBBLE_WFE_NONCEREJECT=0 \
      "$PWD/pebble" -config pebble.json
    curl --disable -fsS --noproxy '*' --retry 6 --retry-connrefused --retry-delay 1 \
      "https://$domain:15000/roots/0" -o /usr/local/share/ca-certificates/cx-pebble.crt
    update-ca-certificates >/dev/null
    printf 'server = %s\n' "$server" > /etc/letsencrypt/cli.ini
    echo 'PASS private Pebble ready on loopback with HTTP-01 on TCP 80'
    ;;
  renew)
    config="/etc/letsencrypt/renewal/$domain.conf"
    grep -Fxq "server = $server" "$config"
    grep -Fxq 'authenticator = webroot' "$config"
    grep -Fq '/usr/bin/systemctl reload nginx' "$config"
    systemctl is-active --quiet certbot.timer
    before=$(serial)
    nginx_pid=$(systemctl show --property=MainPID --value nginx)
    hits=$(grep -c 'GET /.well-known/acme-challenge/.* 200 ' /var/log/nginx/access.log)
    [[ "$nginx_pid" != 0 && "$hits" -gt 0 ]]
    echo 'PASS Certbot issued through Nginx, challenge served, webroot and reload hook persisted'
    certbot renew --server "$server" --non-interactive --force-renewal --no-random-sleep-on-renew \
      --cert-name "$domain" > private-renew.log 2>&1
    expected=$(openssl x509 -in "$live/fullchain.pem" -noout -serial)
    [[ "$before" != "$expected" ]]
    for _ in {1..15}; do
      if [[ "$(serial)" == "$expected" ]]; then break; fi
      sleep 1
    done
    [[ "$(serial)" == "$expected" && "$(systemctl show --property=MainPID --value nginx)" == "$nginx_pid" ]]
    [[ "$(grep -c 'GET /.well-known/acme-challenge/.* 200 ' /var/log/nginx/access.log)" -gt "$hits" ]]
    echo 'PASS fresh HTTP-01 challenge, changed served serial, verified lab chain and unchanged Nginx master'
    ;;
  *) exit 2 ;;
esac
