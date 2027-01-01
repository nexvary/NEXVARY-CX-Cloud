<?php
use App\Services\PBX\InterruptedCapture;
require '/app/vendor/autoload.php';
chdir(__DIR__);
$key=random_bytes(32);
$path=__DIR__.'/capture3.wav';$before=hash_file('sha256',$path);
$size=((int)file_get_contents('checkpoint')-44)/2;
$digest=substr(file_get_contents('check'),0,64);
$copy=fn()=>InterruptedCapture::quarantine($path,$size,$digest,80000,__DIR__,$key);
$f=$copy();
if($copy()!==$f||hash_file('sha256',$path)!==$before) throw new Exception('duplicate or original changed');
$data=file_get_contents($f);
$decoded=sodium_crypto_secretbox_open(substr($data,24),substr($data,0,24),$key);
if(hash('sha256',substr($decoded,44))!==$digest)throw new Exception('wrong data');
file_put_contents('decoded.wav',$decoded);
echo "PASS sealed twice, one output, original unchanged; verified samples $size missing from 10s plan ".(80000-$size)."\n";
