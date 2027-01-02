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
$n=9200;
$xml="<include>\n<context name=\"lab\">\n";
foreach(file('/tmp/times5') as $row){
  [$date,$time,$zone,$start,$end,$overnight,$tone]=explode(' ',trim($row));
  $n++;
  $today=(new DateTimeImmutable("$date $time UTC"))->setTimezone(new DateTimeZone($zone));
  $day=($overnight && $today->format('H:i')<'12:00')?$today->modify('-1 day'):$today;
  $hours=BusinessHours::create(['tenant_id'=>$tenant->id,'name'=>'Hours'.$n,'timezone'=>$zone,'enabled'=>true,
  'holidays'=>[], 'schedule'=>[['day'=>(string)((int)$day->format('w')+1),'open_time'=>$start,'close_time'=>$end]]]);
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
file_put_contents($root.'/schedule.xml',$xml."</context>\n</include>\n");
echo $root;
