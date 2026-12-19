<?php

namespace App\Services\PBX;

use App\Models\Did;
use App\Models\InboundRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InboundNumberPolicy
{
    public static function assertAvailable(string $number, string $routeId, string $field): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['nexvary:did:'.$number]);

        $assignedDid = Did::withoutGlobalScopes()->where('id', '!=', $routeId)
            ->where('enabled', true)->whereNotNull('destination_type')
            ->whereRaw("regexp_replace(number, '[^0-9]', '', 'g') = ?", [$number])->exists();
        $assignedRoute = InboundRoute::withoutGlobalScopes()->where('id', '!=', $routeId)->where('enabled', true)
            ->whereRaw("regexp_replace(did, '[^0-9]', '', 'g') = ?", [$number])->exists();

        if ($assignedDid || $assignedRoute) {
            throw ValidationException::withMessages([$field => __('This number already has an active inbound route.')]);
        }
    }
}
