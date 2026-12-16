import assert from 'node:assert/strict';
import {ceiling,exportText,report} from '../resources/js/pages/PBX/carrierEvidence.ts';
const call={call_id:'=bad',gateway:'@bad',destination:'+bad',privacy:true,sip:{code:200},
    authorization:'discard',verification:{events:[],display:'=bad'}};
for(const format of ['csv','json'])assert.doesNotMatch(exportText(call,format),/bad|discard|authorization/);
assert.equal(report(call).display,'INCONCLUSIVE');
assert.equal(report(call).headers,'NOT_OBSERVED');
assert.equal(report(call).lastBridgeStatus,'200');
assert.deepEqual(ceiling(['3','61','30','6','100000','100','330299']),{billed:66,total:330300,over:true});
assert.equal(ceiling(['1','5','60','6','1','0','1']).total,1);
assert.equal(ceiling(['1','5','60','0','1','0','1']),null);
assert.equal(ceiling(['1','5','999999999','1','999999999','0','1']),null);
console.log('PASS redaction, SIP uncertainty, tariff rounding, limit and overflow');
