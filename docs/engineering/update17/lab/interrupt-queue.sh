#!/bin/bash
# Observe losses on disposable switches only. A blocked unload does not simulate worker death.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
if (($# == 0)); then
    for fault in module switch; do
        for stage in offer answer; do bash "$0" "$fault" "$stage"; done
    done
    exit
fi
[[ $1 =~ ^(module|switch)$ && $2 =~ ^(offer|answer)$ ]]
test "$(git rev-parse HEAD)" = 0717ac55152df18f09052137c556361c4172a480
source <(sed '/^if .*contact-center/,$d' scripts/queue-lab/run.sh)
[[ $(docker inspect --format '{{.HostConfig.NetworkMode}}' "$switch") == "container:$web" ]]
{ sed -n '1,/^    check(\$snapshot().*Paused agents offered/p' "$lab/probe.php"
cat <<'PHP'
    $id = $ids[0];
    check(api("callcenter_config agent set contact $id sofia/external/8001@127.0.0.1:5081") === '+OK', 'Contact failed');
    check(api("callcenter_config agent set status $id Available") === '+OK', 'Login failed');
    $caller = $originate();
    $state = $argv[2] === 'offer' ? 'Receiving' : 'In a queue call';
    $agent = waitFor(function () use ($name, $state, $id, $caller) {
        $live = array_filter(rows("callcenter_config queue list agents $name"), fn ($a) => in_array($a['state'], ['Receiving', 'In a queue call']));
        check(count($live) <= 1, 'Duplicate offer');
        $agent = array_values($live)[0] ?? null;
        return $agent && $agent['name'] === $id && $agent['state'] === $state
            && ($state === 'Receiving' || api("uuid_getvar $caller signal_bond") === $agent['uuid']) ? $agent : false;
    }, 'Stage missed');
    echo $argv[2].' caller='.$caller.' agent=8001 state='.$state.' leg='.($agent['uuid'] ?: 'pending').PHP_EOL;
    if ($argv[3] === 'module') {
        api('bgapi unload mod_callcenter');
        foreach ([150000, 1100000] as $us) {
            usleep($us);
            echo 'module='.api('module_exists mod_callcenter').' caller='.api("uuid_exists $caller").' bond='.api("uuid_getvar $caller signal_bond").PHP_EOL;
        }
    }
}
PHP
} | docker exec -i "$web" sh -c 'cat >/tmp/fault.php'
echo "Inject $1 at $2"
docker exec "$web" php /tmp/fault.php 2 "$2" "$1"
if [[ $1 == switch ]]; then
    docker kill --signal=KILL "$switch" >/dev/null
    test "$(docker inspect --format '{{.State.ExitCode}}' "$switch")" = 137
    echo "LOST $2 on switch exit 137"
fi
