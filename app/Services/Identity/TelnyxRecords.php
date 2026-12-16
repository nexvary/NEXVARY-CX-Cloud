<?php

namespace App\Services\Identity;

use App\Services\Telnyx\TelnyxService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Only operator-sealed, dedicated accounts. No browser-supplied provider identifiers. */
final class TelnyxRecords extends TelnyxService
{
    private const UNAVAILABLE = ['status'=>'PROVIDER_RECORD_UNAVAILABLE'];

    private static function binding(string $tenant, string $gateway): ?array
    {
        $sealed = config('nexvary.telnyx.diagnostic_bindings');
        if (!$sealed) return null;
        $bindings = json_decode(Crypt::decryptString($sealed), true, 16, JSON_THROW_ON_ERROR);
        $shared = config('nexvary.telnyx.api_key');
        $keys = $shared ? [hash('sha256', Crypt::decryptString($shared))=>true] : [];
        $connections = $accounts = $pairs = [];
        $match = null;
        foreach ($bindings as $b) {
            $key = $b['key'];
            $id = $b['connection'];
            $account = $b['account'];
            $pair = $b['tenant'].'/'.$b['gateway'];
            if (($b['dedicated'] ?? false) !== true || !is_string($key) || trim($key) !== $key || !$key
                || !is_string($id) || !preg_match('/\A[0-9]{1,24}\z/', $id)
                || !is_string($account) || !trim($account)) return null;
            $hash = hash('sha256', $key);
            if (isset($keys[$hash]) || isset($connections[$id]) || isset($accounts[$account]) || isset($pairs[$pair])) return null;
            $keys[$hash] = $connections[$id] = $accounts[$account] = $pairs[$pair] = true;
            if ($tenant === $b['tenant'] && $gateway === $b['gateway']) $match = $b;
        }
        return $match;
    }

    public static function lookup(array $local, bool $refresh): array
    {
        try {
            $b = self::binding($local['tenant'], $local['gateway']);
            if (!$b) return ['status'=>'SCOPE_REQUIRED'];
            if (!$refresh) return ['status'=>'CONFIGURED'];
            $cooldown = 'cid:telnyx:'.hash('sha256', $b['connection']);
            if (Cache::has($cooldown)) return ['status'=>'RATE_LIMITED'];
            $result = (new self($b['key']))->search($b, $local);
            if ($result['status'] === 'RATE_LIMITED') Cache::put($cooldown, true, 60);
            return $result;
        } catch (\Throwable) {
            return self::UNAVAILABLE;
        }
    }

    private function search(array $binding, array $local): array
    {
        $id = $binding['connection'];
        $response = $this->readOnly('/credential_connections/'.$id, []);
        if (isset($response['status'])) return $response;
        $out = $response['data']['outbound'] ?? null;
        if (($response['data']['id'] ?? null) !== $id || !is_array($out)) return ['status'=>'INVALID_RESPONSE'];
        $ani = $out['ani_override'] ?? null;
        $mode = $out['ani_override_type'] ?? null;
        $info = ['override'=>is_string($ani) ? ($ani !== '' ? 'SET' : 'OFF') : 'UNKNOWN',
            'mode'=>$ani && in_array($mode, ['always','normal','emergency'], true) ? $mode : 'UNKNOWN'];

        // Public DetailRecord.oneOf omits SIP. Require an independently verified account dictionary.
        $map = $binding['fields'] ?? [];
        foreach (['connection','destination','ref'] as $required) {
            if (!isset($map[$required])) return $info + ['status'=>'SCHEMA_REQUIRED'];
        }
        foreach ($map as $field) {
            if (!is_string($field) || !preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $field)) return $info + ['status'=>'SCHEMA_REQUIRED'];
        }
        if (count(array_unique($map)) !== count($map)) return $info + ['status'=>'SCHEMA_REQUIRED'];
        $anchor = $binding['calls'][$local['uuid']] ?? [];
        $local['connection'] = $id;
        $local['ref'] = $anchor['ref'] ?? null;
        $local['outboundSip'] = $anchor['outboundSip'] ?? null;
        $local['destinationHash'] = self::digest($local['destination']);
        if (!$local['destinationHash']) return $info + self::UNAVAILABLE;
        $records = [];
        $pages = null;
        for ($page=1; $page<=3; $page++) {
            $response = $this->readOnly('/detail_records', [
                'filter[record_type]'=>'sip-trunking', 'filter['.$map['connection'].']'=>$id,
                'filter[started_at][gte]'=>gmdate('Y-m-d\TH:i:s\Z', $local['at']-5),
                'filter[started_at][lt]'=>gmdate('Y-m-d\TH:i:s\Z', $local['at']+6),
                'page[number]'=>$page, 'page[size]'=>25,
            ]);
            if (isset($response['status'])) return $info + $response;
            $rows = $response['data'] ?? null;
            $total = $response['meta']['total_pages'] ?? null;
            $pages ??= $total;
            if (!is_int($total) || $total < 0 || $total !== $pages || ($total === 0 && $rows)
                || ($response['meta']['page_number'] ?? null) !== $page
                || !is_array($rows) || !array_is_list($rows) || count($rows)>25) return $info + ['status'=>'INVALID_RESPONSE'];
            if ($total > 3) return $info + ['status'=>'PAGE_LIMIT'];
            foreach ($rows as $row) {
                $record = self::normalize($row, $map, $local);
                if (!$record) return $info + ['status'=>'INVALID_RESPONSE'];
                $records[] = $record;
            }
            if ($page >= $total) break;
        }
        $match = CarrierDiagnostics::correlate($local, $records, $local['at'] > time()-86400);
        if ($match['status'] === 'EXACT_MATCH') {
            foreach ($records as $row) {
                if ($row['ref'] !== $local['ref']) continue;
                $match['reference'] = substr(hash_hmac('sha256', $row['ref'], config('app.key')), 0, 16);
                $match += array_intersect_key($row, array_flip(['cost','currency','seconds','disposition']));
                break;
            }
        }
        return $info + $match;
    }

    private static function digest(string $number): ?string
    {
        return preg_match('/\A\+?([1-9][0-9]{6,14})\z/', $number, $m)
            ? hash_hmac('sha256', $m[1], config('app.key')) : null;
    }

    private static function normalize(array $row, array $fields, array $local): ?array
    {
        $value = static fn ($name) => isset($fields[$name]) ? ($row[$fields[$name]] ?? null) : null;
        $start = $row['started_at'] ?? '';
        if (($row['record_type'] ?? null) !== 'sip-trunking' || $value('connection') !== $local['connection']
            || !preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)\z/', $start)
            || ($at = strtotime($start)) === false || abs($at-$local['at']) > 5
            || !is_string($value('ref')) || !preg_match('/\A[A-Za-z0-9_-]{1,96}\z/', $value('ref'))
            || !is_string($value('destination')) || !($hash = self::digest($value('destination')))) return null;
        $record = array_intersect_key($local, array_flip(['tenant','gateway','connection']))
            + ['at'=>$at,'ref'=>$value('ref'),'destinationHash'=>$hash];
        foreach (['outboundSip'=>'/\A[!-~]{1,255}\z/', 'currency'=>'/\A[A-Z]{3}\z/',
            'cost'=>'/\A\d{1,12}(?:\.\d{1,10})?\z/', 'disposition'=>'/\A[a-zA-Z_ -]{1,40}\z/'] as $key=>$pattern) {
            if (is_string($value($key)) && preg_match($pattern, $value($key))) $record[$key] = $value($key);
        }
        if (is_int($value('seconds')) && $value('seconds') >= 0) $record['seconds'] = $value('seconds');
        return $record;
    }
}
