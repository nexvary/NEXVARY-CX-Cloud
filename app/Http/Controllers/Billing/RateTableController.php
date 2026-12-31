<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\RateTable;
use App\Services\Billing\RateCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            'currency'    => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'description' => ['nullable', 'string'],
        ]);

        $validated['enabled'] = $request->boolean('enabled', true);
        DB::transaction(function () use ($validated, $request) {
            $this->recordRevision(RateTable::create($validated), $request, 'create', []);
        });

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_created'));
    }

    public function show(Request $request, RateTable $rate): Response
    {
        $rate->load('rates');

        return Inertia::render('Billing/Rates/Show', [
            'archives' => $request->user()->isPlatformAdministrator()
                ? DB::table('tariff_archives')->where('rate_table_id', $rate->id)->latest('imported_at')
                    ->get(['id', 'imported_at', 'first_enabled_at', 'sha256', 'actor_id']) : [],
            'table' => $rate, 'can_manage' => $request->user()->isPlatformAdministrator(),
        ]);
    }

    public function archive(Request $request, string $archive): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $record = DB::table('tariff_archives')->where('id', $archive)->first();
        abort_unless($record, 404);
        abort_unless(hash_equals($record->sha256, hash('sha256', $record->source_csv)), 409);

        return response($record->source_csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="tariff-'.$archive.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function restore(Request $request, string $archive, RateCsv $csv): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        return redirect()->route('billing.rates.show', $csv->restore($archive, $request->user()->id));
    }

    public function import(Request $request, RateTable $rate, RateCsv $csv): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $data = $request->validate([
            'csv' => ['required', 'file', 'max:6144'],
            'reason' => ['nullable', 'string', 'max:160', 'not_regex:/[[:cntrl:]]/'],
        ]);
        if ($request->boolean('schedule')) {
            $csv->importWindows($rate, $request->file('csv'), $request->user()->id, $data['reason'] ?? null);
        } else {
            $csv->import($rate, $request->file('csv'), $request->user()->id, $data['reason'] ?? null);
        }

        return redirect()->route('billing.rates.show', $rate);
    }

    public function export(Request $request, RateTable $rate, RateCsv $csv): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        $schedule = $request->boolean('schedule');

        return response($schedule ? $csv->exportWindows($rate) : $csv->export($rate), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.($schedule ? 'windows-' : 'rates-').$rate->id.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
            'currency'    => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'description' => ['nullable', 'string'],
            'enabled'     => ['boolean'],
        ]);
        DB::transaction(function () use ($rate, $data, $request) {
            $locked = RateTable::lockForUpdate()->findOrFail($rate->id);
            if ($locked->currency !== $data['currency']) {
                $this->guardSchedule($locked);
            }
            if (!$locked->enabled && ($data['enabled'] ?? false)) {
                DB::table('tariff_archives')->where('rate_table_id', $locked->id)
                    ->whereNull('first_enabled_at')->update(['first_enabled_at' => now()]);
            }
            $before = $locked->only(['name', 'currency', 'enabled']);
            $locked->update($data);
            if ($locked->wasChanged(['name', 'currency', 'description', 'enabled'])) {
                $this->recordRevision($locked, $request, 'update', $before);
            }
        });

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_updated'));
    }

    public function destroy(Request $request, RateTable $rate): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        DB::transaction(function () use ($rate, $request) {
            $locked = RateTable::lockForUpdate()->findOrFail($rate->id);
            $this->guardSchedule($locked);
            $this->recordRevision($locked, $request, 'retire', $locked->only(['name', 'currency', 'enabled']));
            $locked->delete();
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('billing.rates.index')
                         ->with('success', __('messages.rate_table_deleted'));
    }

    private function recordRevision(RateTable $table, Request $request, string $event, array $before): void
    {
        $archives = DB::table('tariff_archives')->where('rate_table_id', $table->id)
            ->orderBy('id')->get(['id', 'sha256', 'first_enabled_at']);
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $request->user()->id, 'action' => 'billing.rates.'.$event,
            'new_values' => json_encode([
                'table' => $table->id, 'before' => $before, 'effective_at' => now('UTC')->toIso8601String(),
                'after' => $event === 'retire' ? null : $table->only(['name', 'currency', 'enabled']),
                'archives' => $archives,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function guardSchedule(RateTable $table): void
    {
        if (DB::table('billing_rate_versions')->whereIn('rate_id', $table->rates()->select('id'))->exists()) {
            throw ValidationException::withMessages(['currency' => __('billing_accounts.scheduled_tariff')]);
        }
    }
}
