#!/bin/bash
set -euo pipefail
[[ -f /.dockerenv && ${CX_MANAGED_WEB_LAB:-} == ephemeral && ${DB_HOST:-} == /tmp && ${DB_PORT:-} == 55791 ]] || exit 1
cd /work
export NEXVARY_CDR_SECRET="$(openssl rand -hex 32)"
export NEXVARY_OUTBOUND_ADMISSION_URL=https://127.0.0.1
export NEXVARY_OUTBOUND_ADMISSION_SECRET="$(cat /qa/admission)"
ready=false
for attempt in {1..40}; do
    if [[ -f /qa/ready && -S /run/nexvary-cx-fusionpbx/gateway.sock ]] &&
        php -r 'require "/var/www/fusionpbx/resources/require.php";
            exit(trim((string)event_socket::api("module_exists mod_xml_cdr")) === "true"
                && str_contains((string)event_socket::api("sofia status"), "RUNNING") ? 0 : 1);'; then
        ready=true
        break
    fi
    sleep 1
done
if [[ $ready != true ]]; then
    echo 'Timed out waiting for the isolated broker, registrar and FreeSWITCH.' >&2
    exit 1
fi
for kind in Gateway Inbound Outbound; do
    case "$kind" in
        Inbound) db=cx_05_inbound_web;;
        Gateway) db=cx_closure_gateway_web;;
        Outbound) db=cx_last_telephony;;
    esac
    echo "Running $kind"
    env DB_DATABASE="$db" "CX_FUSION_${kind^^}_WEB_FIXTURE=isolated" php vendor/bin/pest \
        "tests/Feature/ManagedFusionPbx${kind}LiveTest.php" --colors=never --fail-on-skipped --fail-on-warning > /tmp/test-result 2>&1 ||
        { echo "$kind failed. Raw fixture data suppressed."; exit 1; }
    grep '1 passed' /tmp/test-result
done
test "$(cat /qa/accepted)" -ge 1
test "$(PGUSER=postgres PGHOST=/tmp PGPORT=55791 psql -d fusionpbx -Atc "select count(*) from v_gateways where enabled")" = 2
test "$(PGUSER=postgres PGHOST=/tmp PGPORT=55791 psql -d fusionpbx -Atc "select count(*) from v_dialplans where dialplan_enabled and dialplan_xml like '%outbound.lua%'")" = 1
