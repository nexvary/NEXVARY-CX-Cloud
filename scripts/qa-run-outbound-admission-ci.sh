#!/usr/bin/env bash
set -Eeuo pipefail

: "${GITHUB_ACTIONS:?Requires an isolated Docker CI runner}"
compose=(docker compose --env-file deploy/.env)
app_id=$("${compose[@]}" ps -q app)
switch_id=$("${compose[@]}" ps -q freeswitch)
app_ip=$(docker inspect --format '{{with index .NetworkSettings.Networks "nexvary_net"}}{{.IPAddress}}{{end}}' "$app_id")
[[ -n "$app_ip" && -n "$switch_id" ]]
fs() {
    # shellcheck disable=SC2016
    docker exec "$switch_id" sh -c 'fs_cli -H 127.0.0.1 -p "$FREESWITCH_ESL_PASSWORD" -x "$1"' sh "$1" | tr -d '\r'
}

private=$(mktemp -d)
ssl_port=18446
backend_port=18111
certificate_path=$(fs 'global_getvar certs_dir')/cacert.pem
[[ "$certificate_path" == /*/cacert.pem && "$certificate_path" != *[[:space:]]* ]]
cdr_target=/etc/freeswitch/autoload_configs/xml_cdr.conf.xml
stage="/tmp/nexvary-outbound-admission-$(openssl rand -hex 8)"
proxy_pid=''
restore_cert=false
install_cert=false
restore_cdr=false
curl_was_loaded=$(fs 'module_exists mod_curl')
cdr_was_loaded=$(fs 'module_exists mod_xml_cdr')
cleanup() {
    # Allow any outstanding mod_xml_cdr retry to finish against the
    # original authenticated endpoint before restoring FreeSWITCH.
    if [[ -f "$private/suppliers-deferred" ]]; then sleep 6; fi
    if [[ -n "$proxy_pid" ]]; then kill "$proxy_pid" 2>/dev/null || true; fi
    docker exec "$app_id" sh -c 'if [ -f "$1/server.pid" ]; then kill "$(cat "$1/server.pid")" 2>/dev/null || true; fi' sh "$stage" >/dev/null 2>&1 || true
    if [[ "$restore_cdr" == true ]]; then
        docker exec "$switch_id" cp -p "$stage/xml_cdr.bak" "$cdr_target"
    fi
    if [[ "$restore_cert" == true ]]; then
        docker exec "$switch_id" cp -p "$stage/ca.bak" "$certificate_path" >/dev/null 2>&1 || true
    elif [[ "$install_cert" == true ]]; then
        docker exec "$switch_id" rm -f "$certificate_path" >/dev/null 2>&1 || true
    fi
    docker exec "$switch_id" rm -rf "$stage" >/dev/null 2>&1 || true
    docker exec "$app_id" rm -rf "$stage" >/dev/null 2>&1 || true
    rm -rf "$private"
    # All disposable calls have ended. Reload the restored configuration
    # with a clean switch process, never dlclose an active CDR retry thread.
    if [[ "$restore_cdr" == true ]]; then
        "${compose[@]}" restart freeswitch
        for _ in {1..30}; do
            if fs 'sofia status profile internal' 2>/dev/null | grep 'SIP-IP' >/dev/null &&
                fs 'sofia status profile external' 2>/dev/null | grep 'SIP-IP' >/dev/null; then
                return 0
            fi
            sleep 1
        done
        echo "FreeSWITCH profiles unavailable after restoring the lab" >&2
        exit 1
    fi
}
trap cleanup EXIT

export NEXVARY_OUTBOUND_ADMISSION_URL="https://127.0.0.1:$ssl_port"
export APP_CONFIG_CACHE="$stage/fixture-config.php"
NEXVARY_OUTBOUND_ADMISSION_SECRET=$(openssl rand -hex 32)
NEXVARY_CDR_SECRET=$(openssl rand -hex 32)
export NEXVARY_OUTBOUND_ADMISSION_SECRET NEXVARY_CDR_SECRET
printf '::add-mask::%s\n' "$NEXVARY_OUTBOUND_ADMISSION_SECRET" "$NEXVARY_CDR_SECRET"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=127.0.0.1' -addext 'subjectAltName=IP:127.0.0.1' \
    -keyout "$private/key.pem" -out "$private/ca.pem" >/dev/null 2>&1
chmod 644 "$private/ca.pem"
docker exec "$switch_id" install -m 0755 -d "$stage"
"${compose[@]}" exec -T app mkdir -m 755 "$stage"
if docker exec "$switch_id" test -f "$certificate_path"; then
    docker exec "$switch_id" cp -p "$certificate_path" "$stage/ca.bak"
    restore_cert=true
fi
install_cert=true
docker cp "$private/ca.pem" "$switch_id:$certificate_path"
docker exec "$switch_id" chmod 644 "$certificate_path"
docker cp "$private/ca.pem" "$switch_id:$stage/ca.pem"
docker cp "$private/ca.pem" "$app_id:$stage/ca.pem"
"${compose[@]}" exec -T -e APP_CONFIG_CACHE -e NEXVARY_CDR_SECRET -e "APP_URL=$NEXVARY_OUTBOUND_ADMISSION_URL" \
    -e "FREESWITCH_CONF_DIR=$stage" app php artisan nexvary:pbx:write-cdr-config --ca-file="$stage/ca.pem"
docker exec "$switch_id" cp -p "$cdr_target" "$stage/xml_cdr.bak"
restore_cdr=true
docker exec -u nexvary "$app_id" cat "$stage/autoload_configs/xml_cdr.conf.xml" | docker exec -i "$switch_id" \
    sh -ec 'umask 077; cat >"$1/cdr.xml"; install -o 0 -g 2000 -m 0640 "$1/cdr.xml" "$2"' sh "$stage" "$cdr_target"
# Production config posts CDRs to the authenticated webhook and intentionally
# has no disk log. Enable a private disposable log directory only in this
# isolated integration stack so acceptance can replay exact mod_xml_cdr XML.
cdr_log_dir="$stage/xml_cdr"
export QA_XML_CDR_DIR="$cdr_log_dir"
switch_uid=$(docker exec "$switch_id" stat -c '%u' /proc/1)
[[ "$switch_uid" =~ ^[0-9]+$ ]]
docker exec "$switch_id" install -o "$switch_uid" -g 2000 -m 0750 -d "$cdr_log_dir"
cdr_capture_dir="$private/cdrs"
install -d -m 0700 "$cdr_capture_dir"
export QA_CDR_CAPTURE_DIR="$cdr_capture_dir"
docker exec "$switch_id" sh -ec '
    sed "s#</settings>#  <param name=\"log-dir\" value=\"$1\" /></settings>#" "$2" >"$2.tmp"
    chown --reference="$2" "$2.tmp"
    chmod --reference="$2" "$2.tmp"
    mv "$2.tmp" "$2"
' sh "$cdr_log_dir" "$cdr_target"

if [[ "$curl_was_loaded" != true ]]; then fs 'load mod_curl' >/dev/null; fi
if [[ "$cdr_was_loaded" == true ]]; then fs 'reload mod_xml_cdr' >/dev/null; else fs 'load mod_xml_cdr' >/dev/null; fi
[[ $(fs 'module_exists mod_curl') == true && $(fs 'module_exists mod_xml_cdr') == true ]]
"${compose[@]}" exec -d -T -e APP_CONFIG_CACHE -e NEXVARY_CDR_SECRET -e NEXVARY_OUTBOUND_ADMISSION_SECRET \
    -e NEXVARY_OUTBOUND_ADMISSION_URL -e PHP_CLI_SERVER_WORKERS=4 -e CX_BUNDLE_LAB=synthetic-loopback app \
    sh -c 'echo "$$" > "$1/server.pid"; exec php -S "0.0.0.0:$2" -t public public/index.php' sh "$stage" "$backend_port"
export QA_CDR_INTERRUPTION_DIR="$private"
python3 scripts/qa-outbound-callback-proxy.py "$app_ip" "$backend_port" "$ssl_port" "$private/ca.pem" "$private/key.pem" "$private" &
proxy_pid=$!
for _ in {1..25}; do
    status=$(curl --silent --max-time 2 --cacert "$private/ca.pem" --output /dev/null --write-out '%{http_code}' \
        --data 'check=ready' "$NEXVARY_OUTBOUND_ADMISSION_URL/webhooks/freeswitch/outbound-admission" || true)
    [[ "$status" != 401 ]] || break
    sleep .25
done
[[ "$status" == 401 ]]
# Independent disposable accounts. Preserve every failed exit status in CI.
failed=0
for suite in admission cutoff transfer bundle; do
    echo "Starting settlement suite $suite"
    case $suite in
        admission) args=(scripts/qa-live-outbound-admission.sh) ;;
        cutoff) args=(scripts/qa-live-outbound-admission.sh prepare-cutoff) ;;
        bundle) args=(scripts/qa-live-outbound-admission.sh prepare-bundle) ;;
        transfer) args=(scripts/qa-live-two-gateway-transfer.sh) ;;
    esac
    if ! bash "${args[@]}"; then
        echo "::error::Settlement suite $suite failed"
        failed=1
    fi
done
exit "$failed"
