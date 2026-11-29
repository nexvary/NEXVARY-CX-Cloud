<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocaleController
{
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate(['locale' => ['required', 'in:ar,en']]);
        $request->user()->update(['locale' => $validated['locale']]);

        return response()->json(['locale' => $validated['locale']]);
    }
}
