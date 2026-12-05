<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\BusinessHoursService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BusinessHoursController extends Controller
{
    public function __construct(private BusinessHoursService $service) {}

    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        return Inertia::render('PBX/BusinessHours/Index', [
            'schedules'  => $this->service->list($tenantId),
            'dayNight'   => $this->service->listDayNight($tenantId),
            'extensions' => $this->extensions($tenantId),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($this->tenantId($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->only('name', 'schedule', 'holidays', 'timezone', 'enabled', 'open_destination', 'closed_destination');
        $data['tenant_id'] = $this->tenantId($request);
        $this->service->create($data);

        return redirect()->route('pbx.business-hours.index')->with('success', __('business_hours.created'));
    }

    public function edit(Request $request, BusinessHours $businessHour): Response
    {
        $tenantId = $this->tenantId($request);
        abort_unless($businessHour->tenant_id === $tenantId, 404);

        return $this->form($tenantId, $businessHour);
    }

    private function form(string $tenantId, ?BusinessHours $schedule = null): Response
    {
        return Inertia::render('PBX/BusinessHours/Form', [
            'schedule' => $schedule,
            'extensions' => $this->extensions($tenantId),
        ]);
    }

    private function extensions(string $tenantId): iterable
    {
        return Extension::forTenant($tenantId)->where('enabled', true)->orderBy('number')->get(['number', 'description']);
    }

    public function update(Request $request, BusinessHours $businessHour): RedirectResponse
    {
        abort_unless($businessHour->tenant_id === $this->tenantId($request), 404);
        $data = $request->only('name', 'schedule', 'holidays', 'timezone', 'enabled', 'open_destination', 'closed_destination');

        $this->service->update($businessHour, $data);

        return redirect()->route('pbx.business-hours.index')->with('success', __('business_hours.updated'));
    }

    public function destroy(Request $request, BusinessHours $businessHour): RedirectResponse
    {
        abort_unless($businessHour->tenant_id === $this->tenantId($request), 404);
        $this->service->delete($businessHour);
        return redirect()->route('pbx.business-hours.index')->with('success', __('business_hours.deleted'));
    }

    public function storeDayNight(Request $request): RedirectResponse
    {
        $data = $this->validateDayNight($request);
        $data['tenant_id'] = $this->tenantId($request);
        $this->service->createDayNight($data);

        return redirect()->route('pbx.business-hours.index');
    }

    public function updateDayNight(Request $request, DayNightMode $dayNightMode): RedirectResponse
    {
        abort_unless($dayNightMode->tenant_id === $this->tenantId($request), 404);
        $this->service->updateDayNight($dayNightMode, $this->validateDayNight($request));

        return redirect()->route('pbx.business-hours.index');
    }

    private function validateDayNight(Request $request): array
    {
        return $request->validate([
            'name'              => ['required', 'string', 'max:128'],
            'mode'              => ['required', 'in:day,night'],
            'day_destination'   => ['nullable', 'required_with:night_destination', 'string', 'max:20'],
            'night_destination' => ['nullable', 'required_with:day_destination', 'string', 'max:20'],
            'enabled'           => ['boolean'],
        ]);
    }

    public function toggleDayNight(Request $request, DayNightMode $dayNightMode): RedirectResponse
    {
        abort_unless($dayNightMode->tenant_id === $this->tenantId($request), 404);
        $this->service->toggleMode($dayNightMode);
        return redirect()->route('pbx.business-hours.index');
    }

    public function destroyDayNight(Request $request, DayNightMode $dayNightMode): RedirectResponse
    {
        abort_unless($dayNightMode->tenant_id === $this->tenantId($request), 404);
        $this->service->deleteDayNight($dayNightMode);
        return redirect()->route('pbx.business-hours.index');
    }

    private function tenantId(Request $request): string
    {
        $actor = $request->user();
        if ($actor->tenant_id !== null) {
            return $actor->tenant_id;
        }

        $selection = $request->session()->get('admin_selected_tenant_id');
        abort_unless($actor->hasRole('superadmin') && is_string($selection) && Str::isUuid($selection)
            && Tenant::whereKey($selection)->where('status', 'active')->exists(), 403, __('business_hours.tenant_required'));

        return $selection;
    }
}
