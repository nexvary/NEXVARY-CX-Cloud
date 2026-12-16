<?php
require __DIR__.'/../vendor/autoload.php';
use App\Services\Identity\Carrier;
use App\Services\Identity\Selector;

$count = 0;
function verifyB(bool $match): void {
    global $count;
    if (!$match) throw new RuntimeException('Failed B case '.($count+1));
    $count++;
}
foreach (['+201000000000'=>'EG','+12025550123'=>'US','+14165550123'=>'CA','+442079460123'=>'GB',
    '+905321234567'=>'TR','+966501234567'=>'SA','+971501234567'=>'AE','+97455123456'=>'QA',
    '+33123456789'=>'FR','+4930123456'=>'DE'] as $digits=>$country) {
    $result = Carrier::destination($digits);
    verifyB(($result['country'] ?? null)===$country && $result['e164']===$digits);
    verifyB($result['privateCandidate']===($country==='EG'));
}
verifyB(Carrier::destination('01000000000','EG')['e164']==='+201000000000');
foreach (['*67','112','++14165550123',"+12025550123\r\n",'000123456','+999999999999'] as $invalid) {
    verifyB(Carrier::destination($invalid)===null);
}
foreach (array_keys(Carrier::PROFILES) as $name) {
    $cap = Carrier::capabilities($name);
    verifyB(!$cap['field'] && $cap['enabled']===($name==='Telnyx'));
}
verifyB(Carrier::rejection('Telnyx',403,'D35')==='invalid_origin');
verifyB(Carrier::rejection('Generic SIP',403,'D35')===null);
verifyB(Selector::matches(['queue'=>'q','agent'=>'a'],['queue'=>['q','r'],'agent'=>['a']]));
verifyB(!Selector::matches(['queue'=>'q'],['queue'=>['x']]));
echo "PASS $count CID-B checks\n";
