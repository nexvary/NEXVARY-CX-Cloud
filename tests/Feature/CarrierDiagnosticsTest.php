<?php

use App\Services\Identity\CarrierDiagnostics as Engine;
use App\Services\Identity\TelnyxDiagnostics;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['nexvary.telnyx.diagnostic_scope'=>['tenant'=>'a','gateway'=>'g','dedicated'=>true,'credential_connection'=>'123']]);
    $this->probe = new TelnyxDiagnostics('fixture');
});

it('refuses unbound tenant and gateway before transport', function () {
    expect($this->probe->inspect('b','g')['status'])->toBe('SCOPE_REQUIRED')
        ->and($this->probe->inspect('a','h')['status'])->toBe('SCOPE_REQUIRED');
    Http::assertNothingSent();
});

it('projects bounded GET results without exposing account material', function () {
    $row = ['record_type'=>'sip-trunking','started_at'=>'2026-12-15T00:00:00Z'];
    Http::fakeSequence()->push(['data'=>['id'=>'123','outbound'=>['ani_override'=>'masked'],'password'=>'discard']])
        ->push(['data'=>[$row],'meta'=>['total_pages'=>2,'page_number'=>1]])
        ->push(['data'=>[$row],'meta'=>['total_pages'=>2,'page_number'=>2]]);
    expect($this->probe->inspect('a','g'))->toBe(['status'=>'READABLE','override'=>true,'empty'=>false]);
    Http::assertSentCount(3);
    foreach (Http::recorded() as [$request]) {
        expect($request->method())->toBe('GET')->and($request->url())->toStartWith('https://api.telnyx.com/v2/');
    }
});

it('stops on provider failure without error bodies or automatic retry', function ($code,$expected) {
    Http::fakeSequence()->push(['data'=>['id'=>'123','outbound'=>[]]])->push(['error'=>'discard'],$code);
    expect($this->probe->inspect('a','g'))->toBe(['status'=>$expected]);
    Http::assertSentCount(2);
})->with([[401,'UNAUTHENTICATED'],[403,'READ_DENIED'],[429,'RATE_LIMITED'],[503,'PROVIDER_RECORD_UNAVAILABLE'],[200,'INVALID_RESPONSE']]);

it('requires independent references and rejects cross-tenant or ambiguous evidence', function () {
    $base = ['tenant'=>'a','gateway'=>'g','connection'=>'c','at'=>100,'destinationHash'=>'digest','currency'=>'USD','cost'=>'1.00','seconds'=>60];
    $row = ['ref'=>'first','outboundSip'=>'leg']+$base;
    $local = ['outboundSip'=>'leg']+$base;
    expect(Engine::correlate($local,null)['status'])->toBe('PROVIDER_RECORD_UNAVAILABLE')
        ->and(Engine::correlate($local,[],true)['status'])->toBe('PROVIDER_RECORD_PENDING')
        ->and(Engine::correlate($base,[$row])['status'])->toBe('NO_MATCH')
        ->and(Engine::correlate($local,[['tenant'=>'b']+$row])['status'])->toBe('NO_MATCH')
        ->and(Engine::correlate($local,[$row,$row])['status'])->toBe('STRONG_MATCH')
        ->and(Engine::correlate($local,[$row,['ref'=>'second']+$row])['status'])->toBe('AMBIGUOUS_MATCH')
        ->and(Engine::correlate($row,[$row,['cost'=>'2']+$row])['status'])->toBe('CONFLICTING_EVIDENCE')
        ->and(Engine::correlate($row,[['cost'=>'1.000','seconds'=>61]+$row]))->toBe(['status'=>'EXACT_MATCH','differences'=>['seconds']])
        ->and(Engine::correlate($row,[['cost'=>'2','currency'=>'GBP']+$row])['differences'])->toBe(['currency']);
});

it('separates recipient reports from attribution, policy and SIP success', function () {
    $report = fn ($source,$state)=>['source'=>$source,'state'=>$state,'call'=>'a','at'=>100];
    $events = [$report('wire','PROVIDER_ACCEPTED'),$report('wire','200'),$report('admission','POLICY_APPROVED')];
    $different = $report('recipient','DIFFERENT_NUMBER_DISPLAYED');
    $original = $report('recipient','ORIGINAL_NUMBER_DISPLAYED');
    expect(Engine::assess('a',$events)['events'])->toHaveCount(1)
        ->and(Engine::assess('a',$events)['display'])->toBe('INCONCLUSIVE')
        ->and(Engine::assess('b',[$different])['display'])->toBe('INCONCLUSIVE')
        ->and(Engine::assess('a',[$original])['display'])->toBe('ORIGINAL_NUMBER_DISPLAYED')
        ->and(Engine::assess('a',[$different,$different])['display'])->toBe('DIFFERENT_NUMBER_DISPLAYED')
        ->and(Engine::assess('a',[$different])['rewrite'])->toBeFalse()
        ->and(Engine::assess('a',[$original,$different])['display'])->toBe('CONFLICTING_EVIDENCE');
});
