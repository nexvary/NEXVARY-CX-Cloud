<?php

use App\Services\Identity\Selector;

require __DIR__.'/../app/Services/Identity/Selector.php';
$count = 0;
function checkCid(bool $result): void {
    global $count;
    if (!$result) {
        throw new RuntimeException('CID check '.($count + 1));
    }
    $count++;
}
foreach ([" +12025550123", "+12025550123\r\nX: value", "+12025550123\n", '+0000000', '*67', 'sip:109', null] as $n) {
    checkCid(!Selector::number($n));
}
$item = ['number' => '+12025550123', 'expires' => 100, 'tenant' => 'T', 'bindings' => ['G' => 'v1'],
    'lines' => ['109'], 'routes' => ['R'], 'groups' => [], 'state' => 'active', 'kind' => 'company', 'private' => true];
$context = ['tenant' => 'T', 'gateway' => 'G', 'route' => 'R', 'extension' => '109', 'binding' => 'v1',
    'destination' => '+201000000000', 'privacy' => 'optional'];
$rule = ['id' => 'one', 'conditions' => ['prefix' => '201'], 'enabled' => true, 'priority' => 10, 'identity' => 'A'];
$pool = ['A' => $item, 'B' => ['kind' => 'default'] + $item];
checkCid(Selector::choose($pool, [], $context, 'company', true, 99)['id'] === 'A');
checkCid(Selector::choose($pool, [], $context, 'default', false, 99)['id'] === 'B');
checkCid(Selector::choose($pool, [['priority'=>20,'identity'=>'B']+$rule,$rule], $context, 'route', false, 99)['rule'] === 'one');
foreach (['tenant','route','binding','gateway','extension'] as $key) {
    checkCid(!Selector::eligible($item, [$key=>'other']+$context, 99));
}
foreach (['pending','verified','suspended','disabled','rejected'] as $state) {
    checkCid(!Selector::eligible(['state'=>$state]+$item, $context, 99));
}
checkCid(!Selector::eligible($item, $context, 100));
foreach (Selector::SCOPES as $key) {
    $v = $key === 'prefix' ? '20' : 'value';
    checkCid(Selector::matches([$key=>$v], [$key=>$v]+$context));
    checkCid(!Selector::matches([$key=>$v], ['destination'=>'123']));
}
foreach ([[[$rule,$rule], [], 'A',false], [[$rule], [], 'B',false], [[], [], 'route',false],
    [[],['privacy'=>'disabled'],'A',true], [[],['privacy'=>'required'],'A',false]] as [$rules,$override,$id,$private]) {
    try {
        Selector::choose($pool,$rules,$override+$context,$id,$private,99);
        checkCid(false);
    } catch (DomainException) {
        checkCid(true);
    }
}
echo "PASS $count CID checks\n";
