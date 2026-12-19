    $this->get(route('billing.invoices.show', $invoice))->assertInertia(fn ($page) => $page
        ->where('invoice.total', '0.41')->where('invoice.tax', '0.05')->where('invoice.subtotal', '0.36'));
    $url = route('billing.invoices.csv', $invoice);
    $csv = $this->get($url)->assertOk()->streamedContent();
    $rows = explode("\n", trim($csv));
    $entry = $account->ledgerEntries()->where('kind', 'call_debit')->sole();
    expect($rows)->toHaveCount(2)
        ->and(str_getcsv($rows[1], ',', '"', ''))->toBe([$invoice->id, (string) $entry->sequence,
            $entry->getRawOriginal('created_at'), 'GBP', '0.360000']);
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441235',
        'started_at' => now()->subMinutes(2), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $late = $account->ledgerEntries()->where('kind', 'call_debit')->where('id', '<>', $entry->id)->sole();
    expect(app(InvoiceDrafts::class)->create($owner->id, $data, true)->id)->toBe($invoice->id)
        ->and($this->get($url)->assertOk()->streamedContent())->toBe($csv);
    $this->assertDatabaseMissing('billing_invoice_entries', ['billing_ledger_entry_id' => $late->id]);
    $this->assertDatabaseHas('billing_invoice_entries', ['billing_ledger_entry_id' => $entry->id, 'invoice_id' => $invoice->id]);
    $foreign = User::factory()->create(['tenant_id' => $outside->tenant_id])->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($foreign)->get($url)->assertNotFound();
});
