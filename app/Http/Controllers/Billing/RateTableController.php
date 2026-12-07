<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\RateTable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RateTableController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Billing/Rates/Index', [
            'tables' => RateTable::withCount('rates')->latest()->paginate(25),
            'can_manage' => $request->user()->isPlatformAdministrator(),
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        return Inertia::render('Billing/Rates/Form', ['table' => null]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'currency'    => ['required', 'string', 'size:3'],
            'description' => ['nullable', 'string'],
        ]);

        RateTable::create($validated);

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_created'));
    }

    public function show(RateTable $rate): Response
    {
        $rate->load('rates');

        return Inertia::render('Billing/Rates/Show', ['table' => $rate]);
    }

    public function edit(Request $request, RateTable $rate): Response
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        return Inertia::render('Billing/Rates/Form', ['table' => $rate]);
    }

    public function update(Request $request, RateTable $rate): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $rate->update($request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'currency'    => ['required', 'string', 'size:3'],
            'description' => ['nullable', 'string'],
            'enabled'     => ['boolean'],
        ]));

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_updated'));
    }

    public function destroy(Request $request, RateTable $rate): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $rate->delete();

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_deleted'));
    }
}
