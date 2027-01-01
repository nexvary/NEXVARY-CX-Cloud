<?php
// Run only in the disposable network-none PostgreSQL fixture after migrations.
use App\Models\{Tenant,Extension};
use App\Services\PBX\{MailboxCapacity,FaxUsage};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Symfony\Component\HttpKernel\Exception\HttpException;

require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || DB::connection()->getDatabaseName()!=='rc5_lab_test' || count(glob('/sys/class/net/*'))!==1) exit(2);
$quota=app(MailboxCapacity::class);
if ($argc===5) {
    [,$id,$box,$root,$mode]=$argv;
    $tenant=Tenant::findOrFail($id);
    config(['nexvary.freeswitch.voicemail_dir'=>$root,'nexvary.freeswitch.voicemail_max_seconds'=>10]);
    $call=(string) Str::uuid();
    if ($mode==='vm') {
        $ok=$quota->reserve($id,$box,$call,$quota->credential($id,$box,'4101',$tenant->sipDomain()));
    } else {
        try {
            DB::transaction(function () use($id,$box,$call) {
                $current=Tenant::lockForUpdate()->findOrFail($id);
                FaxUsage::record($current,$call,$box,2,3000);
                FaxUsage::record($current,$call,$box,2,3000);
            });
            $ok=true;
        } catch(HttpException $e) {
            if ($e->getStatusCode()!==429) throw $e;
            $ok=false;
        }
    }
    echo $ok?'accepted':'denied';
    exit;
}
$tenant=Tenant::factory()->create(['settings'=>['voicemail_capacity'=>['tenant'=>['messages'=>1]],'fax_limits'=>['tenant'=>['day'=>['out'=>1]]]]]);
$root=sys_get_temp_dir().'/vm-'.Str::uuid();
mkdir($root.'/'.$tenant->sipDomain(),0700,true);
$box=Extension::factory()->create(['tenant_id'=>$tenant->id,'number'=>'4101','enabled'=>true,'voicemail_enabled'=>true]);
foreach(['vm','fax'] as $mode) {
    $workers=[];
    for($i=0;$i<4;$i++){
        $p=new Process([PHP_BINARY,__FILE__,$tenant->id,$box->id,$root,$mode]);
        $p->start();
        $workers[]=$p;
    }
    $out=[];
    foreach($workers as $p){
        if($p->wait()!==0) throw new RuntimeException('capacity worker failed');
        $out[]=$p->getOutput();
    }
    sort($out);
    if($out!==['accepted','denied','denied','denied']) throw new RuntimeException('capacity race');
    echo "PASS $mode four processes, one admission\n";
}
$holds=$tenant->fresh()->settings['mailbox_holds'];
if(count($holds)!==1||DB::table('fax_usage')->where('tenant_id',$tenant->id)->count()!==1) throw new RuntimeException('duplicate');
$quota->release($tenant,array_key_first($holds));
if($tenant->fresh()->settings['mailbox_holds']) throw new RuntimeException('stale hold');
rmdir($root.'/'.$tenant->sipDomain());
rmdir($root);
echo "PASS one fax usage row after replay and zero remaining voicemail holds\n";
