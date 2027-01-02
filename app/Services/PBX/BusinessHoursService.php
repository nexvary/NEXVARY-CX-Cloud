<?php

namespace App\Services\PBX;

use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\InboundRoute;
use App\Models\Tenant;
use DOMDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessHoursService
{
    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $switch,
    ) {}

    public function list(string $tenantId): Collection
    {
        return BusinessHours::forTenant($tenantId)->orderBy('name')->get();
    }

    public function create(array $data): BusinessHours
    {
        PbxMode::requireLocalManagement();
        return DB::transaction(function () use ($data) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($data['tenant_id']);
            $validated = $this->validate($data, $tenant->id);
            $hours = BusinessHours::create([
                'enabled' => true,
                ...$validated,
                'tenant_id' => $tenant->id,
            ]);
            if ($hours->enabled && ($hours->schedule !== [] || $hours->hasDestinations())) {
                $this->publish($hours, $tenant);
            }

            return $hours;
        });
    }

    public function update(BusinessHours $bh, array $data): BusinessHours
    {
        PbxMode::requireLocalManagement();

        return DB::transaction(function () use ($bh, $data) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($bh->tenant_id);
            $hours = BusinessHours::forTenant($bh->tenant_id)->lockForUpdate()->findOrFail($bh->id);
            $previous = $hours->only('name', 'schedule', 'holidays', 'timezone', 'enabled', 'open_destination', 'closed_destination');
            $hours->fill($this->validate(array_replace($previous, $data), $tenant->id));
            if (!$hours->enabled || !$hours->hasDestinations()) {
                $this->requireNoInboundReferences($hours->tenant_id, 'business_hours', $hours->id);
            }
            $hours->save();
            $this->publish($hours, $tenant);

            return $hours;
        });
    }

    public function delete(BusinessHours $bh): void
    {
        PbxMode::requireLocalManagement();

        DB::transaction(function () use ($bh) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($bh->tenant_id);
            $hours = BusinessHours::forTenant($bh->tenant_id)->lockForUpdate()->findOrFail($bh->id);
            $this->requireNoInboundReferences($hours->tenant_id, 'business_hours', $hours->id);
            $hours->enabled = false;
            $this->publish($hours, $tenant);
            $hours->delete();
        });
    }

    public function listDayNight(string $tenantId): Collection
    {
        return DayNightMode::forTenant($tenantId)->orderBy('name')->get();
    }

    public function createDayNight(array $data): DayNightMode
    {
        PbxMode::requireLocalManagement();

        return DB::transaction(function () use ($data) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($data['tenant_id']);
            $profile = DayNightMode::create([
                ...$this->validateDayNight($data, $tenant->id), 'tenant_id' => $tenant->id,
            ])->refresh();
            if ($profile->enabled && $profile->hasDestinations()) {
                $this->publishDayNight($profile, $tenant);
            }

            return $profile;
        });
    }

    public function updateDayNight(DayNightMode $dnm, array $data): DayNightMode
    {
        return $this->changeDayNight($dnm, $data);
    }

    public function toggleMode(DayNightMode $dnm): DayNightMode
    {
        return $this->changeDayNight($dnm, [], toggle: true);
    }

    public function deleteDayNight(DayNightMode $dnm): void
    {
        PbxMode::requireLocalManagement();

        DB::transaction(function () use ($dnm) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($dnm->tenant_id);
            $profile = DayNightMode::forTenant($tenant->id)->lockForUpdate()->findOrFail($dnm->id);
            $this->requireNoInboundReferences($tenant->id, 'day_night', $profile->id);
            $profile->enabled = false;
            $this->publishDayNight($profile, $tenant);
            $profile->delete();
        });
    }

    private function changeDayNight(DayNightMode $dnm, array $data, bool $toggle = false): DayNightMode
    {
        PbxMode::requireLocalManagement();

        return DB::transaction(function () use ($dnm, $data, $toggle) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($dnm->tenant_id);
            $profile = DayNightMode::forTenant($tenant->id)->lockForUpdate()->findOrFail($dnm->id);
            $previous = $profile->only('name', 'mode', 'day_destination', 'night_destination', 'enabled');
            if ($toggle) {
                $data['mode'] = $profile->mode === 'day' ? 'night' : 'day';
            }
            $profile->fill($this->validateDayNight(array_replace($previous, $data), $tenant->id, $toggle));
            if (!$profile->enabled || !$profile->hasDestinations()) {
                $this->requireNoInboundReferences($tenant->id, 'day_night', $profile->id);
            }
            $profile->save();
            if ($profile->hasDestinations() || (filled($previous['day_destination']) && filled($previous['night_destination']))) {
                $this->publishDayNight($profile, $tenant);
            }

            return $profile;
        });
    }

    private function validateDayNight(array $data, string $tenantId, bool $selectedOnly = false): array
    {
        $number = ['bail', 'nullable', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN];
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:128'],
            'mode' => ['required', 'in:day,night'],
            'enabled' => ['boolean'],
            'day_destination' => $number,
            'night_destination' => $number,
        ])->validate();
        if (($validated['enabled'] ?? true) && filled($validated['day_destination'] ?? null) && filled($validated['night_destination'] ?? null)) {
            $destination = [Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed()];
            $fields = $selectedOnly ? [$validated['mode'].'_destination'] : ['day_destination', 'night_destination'];
            Validator::make($validated, array_fill_keys($fields, $destination))->validate();
        }

        return $validated;
    }

    private function publishDayNight(DayNightMode $profile, Tenant $tenant): void
    {
        $domain = $tenant->sipDomain();
        $xml = $profile->enabled && $profile->hasDestinations() ? (new BusinessHoursDialplan())->renderDayNight($profile, $domain) : null;
        $this->config->reconcileDayNightDialplan($domain, $profile->id, $xml, $this->switch->reloadDialplan(...));
    }

    private function validate(array $data, string $tenantId): array
    {
        $time = 'regex:/\\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\\z/';
        $extension = ['bail', 'nullable', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN];
        if ($data['enabled'] ?? true) {
            $extension[] = Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed();
        }
        $destination = function (string $field) use ($data, $tenantId, $extension) {
            if (!is_string($data[$field] ?? null) || !str_starts_with($data[$field], 'Q:')) {
                return $extension;
            }

            return ['bail', 'string', 'max:20', function ($key, $value, $fail) use ($tenantId) {
                $number = substr($value, 2);
                if (!preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $number)
                    || !\App\Models\CallQueue::forTenant($tenantId)->where('enabled', true)->where('extension', $number)->exists()) {
                    $fail(__('validation.exists', ['attribute' => $key]));
                }
            }];
        };
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:128'],
            'schedule' => ['present', 'array', 'list', 'max:128'],
            'schedule.*' => ['required', 'array:day,open_time,close_time'],
            'schedule.*.day' => ['required', 'string', 'regex:/\\A[1-7](?:-[1-7])?\\z/'],
            'schedule.*.open_time' => ['required', 'string', $time],
            'schedule.*.close_time' => ['required', 'string', $time],
            'holidays' => ['nullable', 'array', 'list', 'max:366'],
            'holidays.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'timezone' => ['required', 'string', 'max:64', 'timezone:all'],
            'enabled' => ['boolean'],
            'open_destination' => ['required_with:closed_destination', ...$destination('open_destination')],
            'closed_destination' => ['required_with:open_destination', ...$destination('closed_destination')],
        ]);

        $validator->after(function ($validator) use ($data) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($data['schedule'] as $index => $slot) {
                $days = explode('-', $slot['day'], 2);
                if (isset($days[1]) && (int) $days[1] < (int) $days[0]) {
                    $validator->errors()->add("schedule.{$index}.day", __('business_hours.day_range'));
                }
                if (str_pad($slot['close_time'], 8, ':00') === str_pad($slot['open_time'], 8, ':00')) {
                    $validator->errors()->add("schedule.{$index}.close_time", __('business_hours.interval'));
                }
            }
        });

        return $validator->validate();
    }

    private function publish(BusinessHours $hours, Tenant $tenant): void
    {
        $domain = $tenant->sipDomain();
        $xml = null;
        if ($hours->enabled) {
            if ($hours->hasDestinations()) {
                $recognized = $this->switch->supportsTimezone($hours->timezone);
                abort_if($recognized === null, 503, __('business_hours.timezone_unreachable'));
                if (!$recognized) {
                    throw ValidationException::withMessages(['timezone' => __('business_hours.timezone_unavailable')]);
                }
                $xml = (new BusinessHoursDialplan())->render($hours, $domain);
            } elseif ($hours->schedule !== []) {
                $xml = $this->renderXml($hours, $domain);
            }
        }
        $this->config->reconcileBusinessHoursDialplan($domain, $hours->id, $xml, $this->switch->reloadDialplan(...));
    }

    private function requireNoInboundReferences(string $tenantId, string $type, string $id): void
    {
        $referenced = InboundRoute::forTenant($tenantId)->where('destination_type', $type)
            ->where('destination', $id)->where('enabled', true)->exists();
        if ($referenced) {
            throw ValidationException::withMessages(['enabled' => __('business_hours.schedule_referenced')]);
        }
    }

    private function renderXml(BusinessHours $hours, string $domain): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $extension = $include->appendChild($document->createElement('extension'));
        $extension->setAttribute('name', "nexvary-bh-{$hours->id}");
        $extension->setAttribute('continue', 'true');
        $condition = $extension->appendChild($document->createElement('condition'));
        $condition->setAttribute('field', '${domain_name}');
        $condition->setAttribute('expression', '\\A'.preg_quote($domain).'\\z');

        foreach ($hours->schedule as $slot) {
            if ($slot['open_time'] > $slot['close_time']) {
                $night = new BusinessHours(['schedule' => [$slot]]);
                foreach (app(BusinessHoursDialplan::class)->windows($night) as [$open, $window]) {
                    if ($open) {
                        $interval = $condition->appendChild($document->createElement('condition'));
                        foreach ($window as $attribute => $value) {
                            $interval->setAttribute($attribute, $value);
                        }
                    }
                }
                continue;
            }
            $interval = $condition->appendChild($document->createElement('condition'));
            $interval->setAttribute('wday', $slot['day']);
            $interval->setAttribute('time-of-day', $slot['open_time'].'-'.$slot['close_time']);
        }

        $action = $condition->appendChild($document->createElement('action'));
        $action->setAttribute('application', 'set');
        $action->setAttribute('data', 'business_hours_active=true');
        $antiAction = $condition->appendChild($document->createElement('anti-action'));
        $antiAction->setAttribute('application', 'set');
        $antiAction->setAttribute('data', 'business_hours_active=false');

        $xml = $document->saveXML();
        $verified = new DOMDocument();
        abort_unless($xml !== false && $verified->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING),
            422, __('business_hours.invalid_xml'));

        return $xml;
    }
}
