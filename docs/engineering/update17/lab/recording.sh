# Sourced by run.sh in the network-disabled SIPp lab. Exercise the post-vote
# media action directly. No claim about votes, transfers or masking.
[[ -n ${web:-} && -n ${sw:-} && ${CX_LAB_CAPTURE:-0} == 1 ]] || exit 2
docker exec -i "$web" php <<'PHP'
<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$t = App\Models\Tenant::where('slug','lab')->sole();
$t->update(['settings'=>['recording_consent'=>['active'=>true],'recording_quota_mib'=>1]]);
$root='/tmp/fs/recordings';
mkdir("$root/$t->id",0770,true);
file_put_contents('/tmp/fs/record.lua',strtr(file_get_contents('resources/pbx/recording-reservation.lua'),[
    '__TOKEN__'=>app(App\Services\PBX\RecordingQuota::class)->credential($t->id),
    '__URL__'=>'http://127.0.0.1:8844/webhooks/freeswitch/recording-reservation',
    '__TENANT__'=>$t->id,'__STORAGE__'=>$root,
]));
file_put_contents('/tmp/fs/start.lua',str_replace('__ROOT__',"$root/$t->id", <<<'LUA'
local call=session:get_uuid()
session:setVariable("nexvary_recording_origin",call)
session:setVariable("nexvary_recording_path","__ROOT__/"..call..".wav")
session:setVariable("RECORD_STEREO","true")
session:setVariable("RECORD_BRIDGE_REQ","true")
dofile("/tmp/fs/record.lua")
session:execute("bridge","sofia/external/4102@127.0.0.1:"..session:getVariable("peer_port"))
LUA));
PHP
peer 5614 9730 660
peer 5618 9740 550
peer 5622 9750 660
peer 5626 9760 550
sleep 1
for port in 5614 5622; do
    fs "bgapi originate {domain_name=lab.pbx,peer_port=$((port+4)),absolute_codec_string=PCMU}sofia/external/4101@127.0.0.1:$port &lua(/tmp/fs/start.lua)" >/dev/null
done
sleep 4
holds() {
    sql "select count(*) from tenants, jsonb_object_keys(nullif(settings::jsonb->'recording_capacity_holds','[]'::jsonb)) where slug='lab'"
}
[[ $(fs 'show channels count') == *"4 total."* && $(holds) == 1 ]]
echo 'PASS four connected channels with one recording reservation'
sleep 13
fs 'hupall' >/dev/null
sleep 2
docker exec -i "$web" python3 - <<'PY'
import pathlib,wave,struct
files=list(pathlib.Path('/tmp/fs/recordings').glob('*/*.wav'))
assert len(files)==1,len(files)
with wave.open(str(files[0])) as f:
    print(f.getparams(),files[0].stat().st_size)
    assert 80000 <= f.getnframes() <= 124000 and f.getnchannels()==2 and f.getframerate()==8000 and files[0].stat().st_size < 524288
    frames=f.readframes(f.getnframes())
    samples=struct.unpack('<%dh'%(len(frames)//2),frames)
    assert all(max(samples[i::2])>100 for i in range(2))
PY
[[ $(holds) == 0 ]]
echo 'PASS one bounded stereo recording, both channels audible, no outstanding reservation'
