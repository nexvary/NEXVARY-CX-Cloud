<?php
use App\Models\{BusinessHours,Extension,Tenant};
use App\Services\PBX\{AnnouncementMedia,MailboxSchedule};
use Illuminate\Http\UploadedFile;
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || DB::connection()->getDatabaseName()!=='cx_rc5_test') exit(2);
$root='/tmp/rc5media'.bin2hex(random_bytes(4));
mkdir($root,0700);
config(['nexvary.installed'=>true,'nexvary.freeswitch.fusionpbx'=>false,'nexvary.freeswitch.announcements_dir'=>$root]);
$media=app(AnnouncementMedia::class);
$tenant=Tenant::factory()->create();
foreach(['open'=>440,'closed'=>660,'holiday'=>880] as $name=>$hz){
 $pcm='';
 for($i=0;$i<8000;$i++)$pcm.=pack('v',(int)(5000*sin(2*M_PI*$hz*$i/8000)));
 $wave='RIFF'.pack('V',16036).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,16000,2,16).'data'.pack('V',16000).$pcm;
 $clips[$name]=$media->store($tenant,$name,UploadedFile::fake()->createWithContent('clip.wav',$wave));
}
$open=$media->playback($clips['open']);
$n=9100;
$xml="<include>\n<context name=\"lab\">\n";
foreach(['Africa/Cairo','Asia/Riyadh','America/New_York'] as $zone){
 $today=now($zone);
 foreach(['open','closed','holiday'] as $case){
  $n++;
  $day=$today->hour>=12 ? $today->copy() : $today->copy()->subDay();
  if($case==='closed')$day=$day->copy()->addDays(3);
  $hours=BusinessHours::create(['tenant_id'=>$tenant->id,'name'=>'Office'.$n,'timezone'=>$zone,'enabled'=>true,
  'holidays'=>$case==='holiday'?[$today->format('Y-m-d')]:[],
  'schedule'=>[['day'=>(string)($day->dayOfWeek+1),'open_time'=>'12:00','close_time'=>'11:59']]]);
  $box=new Extension;
  $box->forceFill(['tenant_id'=>$tenant->id,'vm_schedule'=>['hours'=>$hours->id,'closed'=>$clips['closed']->id,'holiday'=>$clips['holiday']->id],'vm_prompt_id'=>$clips['open']->id]);
  $base=<<<XML
<include><extension name="probe-$n"><condition field="destination_number" expression="^$n$">
<action application="answer"/>
<action application="set" data="RECORD_WRITE_ONLY=true"/>
<action application="record_session" data="/tmp/lab/$n.wav"/>
<action application="playback" data="$open"/>
<action application="hangup"/>
</condition></extension></include>
XML;
  $xml.=str_replace(['<include>','</include>'],'',app(MailboxSchedule::class)->render($base,$tenant,$box))."\n";
 }
}
file_put_contents($root.'/schedule.xml',$xml."</context>\n</include>\n");
echo $root;
