#!/bin/bash
# Start the same disposable switch and SIP peers up to the single reservation check.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
lab=docs/engineering/update17/lab
test "$(git rev-parse HEAD)" = 0717ac55152df18f09052137c556361c4172a480
export CX_LAB_CAPTURE=1
source <(sed '/^if .*CX_LAB_CAPTURE/,$d' "$lab/run.sh")
source <(sed '/^sleep 13/,$d' "$lab/recording.sh")
[[ $(docker inspect --format '{{.HostConfig.NetworkMode}}' "$sw") == "container:$web" ]]
docker kill --signal=KILL "$sw" >/dev/null
[[ $(holds) == 1 ]]
docker exec -i "$web" php <<'PHP'
<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$t = App\Models\Tenant::where('slug','lab')->sole();
$quota=app(App\Services\PBX\RecordingQuota::class);
$path='/tmp/fs/recordings/'.$t->id;
$media=collect(glob($path.'/*.wav'))->sole();
$bytes=filesize($media);
if ($bytes<=44 || $bytes>=1048576 || $quota->reserve($t->id,(string)Illuminate\Support\Str::uuid()) !== 0) exit(1);
echo "PASS outstanding hold blocks second capture after SIGKILL, retained bytes $bytes\n";
Illuminate\Support\Carbon::setTestNow(now()->addMinutes(6));
if ($quota->summary($t->fresh())['used_bytes'] !== $bytes) exit(2);
$id=(string)Illuminate\Support\Str::uuid();
$s=$quota->reserve($t->id,$id);
if($s<1 || $t->fresh()->settings['recording_capacity_holds'][$id]['bytes']+$bytes>1048576)exit(3);
$quota->release($t,$id);
if ($quota->summary($t->fresh())['used_bytes'] !== $bytes) exit(4);
echo "PASS stale lease expired at simulated +6m, $s seconds fit remaining quota, cleanup retained partial file\n";
PHP
