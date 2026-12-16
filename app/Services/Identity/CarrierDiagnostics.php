<?php

namespace App\Services\Identity;

/** Internal normalized evidence only. No HTTP inputs, CDR writes or settlement. */
final class CarrierDiagnostics
{
    private const SOURCES = [
        'admission'=>['PRIVACY_REQUESTED','POLICY_APPROVED','POLICY_DENIED'],
        'wire'=>['OUTBOUND_HEADER_VERIFIED'],
        'provider'=>['PROVIDER_ACCEPTED','PROVIDER_REJECTED'],
        'recipient'=>['RECIPIENT_PRIVATE','RECIPIENT_ANONYMOUS','ORIGINAL_NUMBER_DISPLAYED','DIFFERENT_NUMBER_DISPLAYED'],
        'carrier_trace'=>['CARRIER_REWRITE_CONFIRMED'],
    ];

    public static function assess(string $call, array $events): array
    {
        $accepted = $groups = [];
        foreach ($events as $event) {
            $source = $event['source'] ?? '';
            $state = $event['state'] ?? '';
            $at = $event['at'] ?? null;
            if (($event['call'] ?? null) !== $call || !is_string($source) || !is_int($at) || $at <= 0
                || !in_array($state,self::SOURCES[$source] ?? [],true)) {
                continue;
            }
            $accepted[$state.':'.$at] = compact('source','state','at');
            if ($state !== 'PRIVACY_REQUESTED') $groups[$source][$state] = true;
        }
        $conflict = array_filter($groups,static fn ($values)=>count($values)>1)
            || (isset($groups['admission']['POLICY_DENIED']) && (isset($groups['wire']) || isset($groups['provider'])));
        $result = $conflict ? 'CONFLICTING_EVIDENCE' : array_key_first($groups['recipient'] ?? []) ?? 'INCONCLUSIVE';
        return ['events'=>array_values($accepted),'display'=>$result,
            'rewrite'=>!$conflict && isset($groups['carrier_trace']['CARRIER_REWRITE_CONFIRMED'])];
    }

    /** References must originate at the same trusted boundary. Never compare A-leg UUID to B-leg SIP ID. */
    public static function correlate(array $local, ?array $records, bool $pending = false): array
    {
        if ($records === null) return ['status'=>'PROVIDER_RECORD_UNAVAILABLE'];
        $matches = $seen = [];
        foreach ($records as $record) {
            foreach (['tenant','gateway','connection'] as $field) {
                if (!is_string($local[$field] ?? null) || $local[$field]==='' || $local[$field]!==($record[$field] ?? null)) continue 2;
            }
            $ref = $record['ref'] ?? null;
            if (!is_string($ref) || !preg_match('/\A[A-Za-z0-9_-]{1,96}\z/',$ref)) continue;
            if (isset($seen[$ref]) && $seen[$ref] != $record) return ['status'=>'CONFLICTING_EVIDENCE'];
            $seen[$ref] = $record;
            $exact = ($local['ref'] ?? null)===$ref;
            $leg = !empty($local['outboundSip']) && $local['outboundSip']===($record['outboundSip'] ?? null);
            $near = is_int($local['at'] ?? null) && is_int($record['at'] ?? null) && abs($local['at']-$record['at'])<=5;
            $same = !empty($local['destinationHash']) && $local['destinationHash']===($record['destinationHash'] ?? null);
            if (!$exact && !$leg) continue;
            if (!$near || !$same || (!$exact && !empty($local['ref'])) ||
                (!empty($local['outboundSip']) && !empty($record['outboundSip']) && !$leg)) {
                return ['status'=>'CONFLICTING_EVIDENCE'];
            }
            $matches[$ref] = $exact ? 'EXACT_MATCH' : 'STRONG_MATCH';
        }
        if (!$matches) return ['status'=>$pending ? 'PROVIDER_RECORD_PENDING' : 'NO_MATCH'];
        if (count($matches)>1) return ['status'=>'AMBIGUOUS_MATCH'];
        $record = $seen[array_key_first($matches)];
        $diff = [];
        foreach (['currency','seconds','cost'] as $key) {
            if (!isset($record[$key],$local[$key])) continue;
            if ($key==='cost') {
                if (empty($local['currency']) || $local['currency']!==($record['currency'] ?? null)) continue;
                foreach ([$local[$key],$record[$key]] as $amount) {
                    if (!is_string($amount) || !preg_match('/\A\d{1,12}(?:\.\d{1,10})?\z/',$amount)) return ['status'=>'CONFLICTING_EVIDENCE'];
                }
                if (bccomp($local[$key],$record[$key],10)===0) continue;
            }
            if ($local[$key]!==$record[$key]) $diff[] = $key;
        }
        return ['status'=>reset($matches),'differences'=>$diff];
    }
}
