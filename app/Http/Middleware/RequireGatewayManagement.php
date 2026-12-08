<?php

namespace App\Http\Middleware;

use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\PbxMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireGatewayManagement
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!ManagedFusionPbxGateway::available()) {
            PbxMode::requireLocalManagement();
        }

        return $next($request);
    }
}
