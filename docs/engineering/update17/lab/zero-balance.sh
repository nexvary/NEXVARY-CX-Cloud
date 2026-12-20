#!/bin/bash
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
lab=docs/engineering/update17/lab
source <(sed '/^if .*CX_LAB_CAPTURE/,$d' "$lab/run.sh") 0717ac55152df18f09052137c556361c4172a480
sql 'update billing_accounts set balance=0' >/dev/null
{ sed '/^if (\$argv/,$d' "$lab/phone.php"
  cat <<'PHP'
\App\Models\Extension::factory()->create(['tenant_id' => Tenant::sole()->id, 'number' => '110', 'enabled' => true]);
try {
    $api('preview', ['number' => '+201000000000', 'mode' => 'external', 'flexible' => true], $token);
    exit(2);
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'preview failed with HTTP 403') throw $e;
}
$review = $api('preview', ['number' => '110', 'mode' => 'internal'], $token);
if (($review['target'] ?? '') !== '110') exit(3);
echo "PASS denied charged preview and authorized 110\n";
PHP
} | docker exec -i "$web" php | grep '^PASS denied'
peer 5614 9720 660
peer 5610 9710 550
sleep 1
uuid=$(cat /proc/sys/kernel/random/uuid)
fs "bgapi originate {origination_uuid=$uuid,domain_name=lab.pbx,sip_auth_realm=lab.pbx,sip_auth_username=109,nexvary_route_id=$r,nexvary_outbound_destination=201000000000,nexvary_outbound_target=sofia/gateway/nexvary-$g/201000000000}sofia/external/109@127.0.0.1:5614 &lua(/tmp/fs/bridge.lua)" >/dev/null
sleep 3
docker exec "$web" grep -q '^ACK ' /tmp/5614.msg
docker exec "$web" sh -ec 'test -f /tmp/5610.msg && ! grep -q "^INVITE " /tmp/5610.msg'
[[ $(sql 'select count(*) from outbound_call_reservations') == 0 ]]
peer 5616 9730 660
peer 5618 9740 550
sleep 1
fs 'bgapi originate {domain_name=lab.pbx,sip_auth_username=109,sip_auth_realm=lab.pbx}sofia/external/109@127.0.0.1:5616 &bridge(sofia/external/110@127.0.0.1:5618)' >/dev/null
sleep 2
mapfile -t legs < <(fs 'show channels as csv' | grep -E '^[0-9a-f-]{36},' | cut -d, -f1)
[[ ${#legs[@]} == 2 ]]
verify_media "${legs[0]}" "${legs[1]}" internal
fs 'hupall NORMAL_CLEARING' >/dev/null
sleep 2
[[ $(sql 'select count(*) from call_charges') == 0 ]]
[[ $(sql 'select count(*) from outbound_call_reservations') == 0 ]]
echo 'PASS zero balance, no carrier INVITE, internal lab peer bridge and no charge'
