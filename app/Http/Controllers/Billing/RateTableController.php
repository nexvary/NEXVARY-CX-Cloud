<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\RateTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'currency'    => ['required', 'string', 'size:3'],
            'description' => ['nullable', 'string'],
            'enabled'     => ['boolean'],
        ]);
        DB::transaction(function () use ($rate, $data) {
            $locked = RateTable::lockForUpdate()->findOrFail($rate->id);
            if ($locked->currency !== $data['currency']) {
                $this->guardSchedule($locked);
            }
            $locked->update($data);
        });

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_updated'));
    }

    public function destroy(Request $request, RateTable $rate): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        DB::transaction(function () use ($rate) {
            $locked = RateTable::lockForUpdate()->findOrFail($rate->id);
            $this->guardSchedule($locked);
            $locked->delete();
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_deleted'));
    }

    private function guardSchedule(RateTable $table): void
    {
        if (DB::table('billing_rate_versions')->whereIn('rate_id', $table->rates()->select('id'))->exists()) {
            throw ValidationException::withMessages(['currency' => __('billing_accounts.scheduled_tariff')]);
        }
    }
}
