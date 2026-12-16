<?php

namespace App\Services\Identity;

use App\Services\Telnyx\TelnyxService;

/** Operator-bound read probe. A global messaging key does not authorize tenant CDR access. */
final class TelnyxDiagnostics extends TelnyxService
{
    public function inspect(string $tenant, string $gateway, string $period = 'yesterday'): array
    {
        $scope = config('nexvary.telnyx.diagnostic_scope');
        if (!is_array($scope) || !$tenant || !$gateway || ($scope['tenant'] ?? null)!==$tenant
            || ($scope['gateway'] ?? null)!==$gateway || ($scope['dedicated'] ?? null)!==true
            || !is_string($scope['credential_connection'] ?? null)
            || !preg_match('/\A[0-9]{1,24}\z/',$scope['credential_connection'])
            || !in_array($period,['today','yesterday','last_week','last_month'],true)) {
            return ['status'=>'SCOPE_REQUIRED'];
        }
        $id = $scope['credential_connection'];
        try {
            $connection = $this->readOnly('/credential_connections/'.$id,[]);
            if (isset($connection['status'])) return $connection;
            $data = $connection['data'] ?? null;
            if (($data['id'] ?? null)!==$id || !is_array($data['outbound'] ?? null)) return ['status'=>'INVALID_RESPONSE'];
            $outbound = $data['outbound'];
            $override = array_key_exists('ani_override',$outbound) ? !empty($outbound['ani_override']) : null;
            $count = 0;
            for ($page=1;$page<=3;$page++) {
                $response = $this->readOnly('/detail_records',['filter[record_type]'=>'sip-trunking',
                    'filter[date_range]'=>$period,'page[number]'=>$page,'page[size]'=>25]);
                if (isset($response['status'])) return $response;
                $rows = $response['data'] ?? null;
                $total = $response['meta']['total_pages'] ?? null;
                if (!is_array($rows) || !array_is_list($rows) || count($rows)>25 || !is_int($total)
                    || $total<0 || ($total===0 && $rows) || ($response['meta']['page_number'] ?? null)!==$page) {
                    return ['status'=>'INVALID_RESPONSE'];
                }
                foreach ($rows as $row) {
                    if (($row['record_type'] ?? null)!=='sip-trunking' || !is_string($row['started_at'] ?? null)
                        || !preg_match('/^\d{4}-\d{2}-\d{2}T/',$row['started_at']) || strtotime($row['started_at'])===false) {
                        return ['status'=>'INVALID_RESPONSE'];
                    }
                    $count++;
                }
                // Probe permissions only. No account rows, costs or identities cross this boundary.
                if ($page >= $total) return ['status'=>'READABLE','override'=>$override,'empty'=>$count===0];
            }
            return ['status'=>'PAGE_LIMIT'];
        } catch (\Throwable) {
            return ['status'=>'PROVIDER_RECORD_UNAVAILABLE'];
        }
    }
}
