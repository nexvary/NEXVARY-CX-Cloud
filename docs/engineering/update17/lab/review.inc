
it('binds identical prices to different line accounts, freezes the scheduled version and keeps internal preview free', function () use ($phoneJourney) {
    $end = \Carbon\CarbonImmutable::parse('2030-05-01 12:00:30', 'UTC');
    $this->travelTo($end);
    [$first, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview] = $phoneJourney->call($this);
    $this->travelTo($end->subMinute());
    $quote = $preview(true)->assertOk()->json();
    $second = $first->replicate();
    $second->name = 'Another prepaid contract';
    $second->saveOrFail();
    $this->a->forceFill(['billing_account_id' => $second->id])->saveOrFail();
    $next = $preview(true)->assertOk()->json();
    expect($next['tariffReview'])->not->toBe($quote['tariffReview'])
        ->and($next['estimate'])->toBe($quote['estimate']);
    $version = (string) Str::uuid();
    $terms = ['rate_id' => $rates->rates()->sole()->id, 'currency' => 'USD', 'billing_increment' => 1,
        'minimum_duration' => 1, 'from_minute' => 0, 'until_minute' => 1440, 'connection_fee' => 0, 'created_at' => now()];
    DB::table('billing_rate_versions')->insert([
        ['id' => $version, 'rate_per_minute' => '0.60', 'effective_from' => $end->subHours(2)] + $terms,
        ['id' => (string) Str::uuid(), 'rate_per_minute' => '0.40', 'effective_from' => $end->subSeconds(30)] + $terms,
    ]);
    $review = $preview(true)->assertOk()->json();
    expect($review['tariffReview'])->not->toBe($next['tariffReview']);
    $admit($uuid)->assertOk();
    $admit((string) Str::uuid())->assertForbidden();
    $this->travelTo($end);
    foreach ([1, 2] as $attempt) {
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $xml)->assertOk();
    }
    expect(DB::table('call_charges')->sole()->rate_version_id)->toBe($version)
        ->and($second->fresh()->balance)->toBe('0.000000')
        ->and($first->fresh()->balance)->toBe('0.600000');
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'spending_unavailable');
    $admit((string) Str::uuid())->assertForbidden();
    $this->postJson("$this->url/preview", ['number' => '110', 'mode' => 'internal'])->assertOk();
    $this->a->forceFill(['billing_account_id' => $first->id])->saveOrFail();
    $preview(true)->assertOk()->assertJsonPath('estimate', '0.400000 USD');
});
