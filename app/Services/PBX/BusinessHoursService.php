<?php

namespace App\Services\PBX;

use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\Tenant;
use DOMDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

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
        $validated = $this->validate($data);
        $tenant = Tenant::findOrFail($data['tenant_id']);

        return DB::transaction(function () use ($validated, $tenant) {
            $hours = BusinessHours::create([
                'enabled' => true,
                ...$validated,
                'tenant_id' => $tenant->id,
            ]);
            if ($hours->enabled && $hours->schedule !== []) {
                $this->publish($hours, $tenant);
            }

            return $hours;
        });
    }

    public function update(BusinessHours $bh, array $data): BusinessHours
    {
        PbxMode::requireLocalManagement();

        return DB::transaction(function () use ($bh, $data) {
            $hours = BusinessHours::forTenant($bh->tenant_id)->lockForUpdate()->findOrFail($bh->id);
            $previous = $hours->only('name', 'schedule', 'holidays', 'timezone', 'enabled');
            $hours->update($this->validate(array_replace($previous, $data)));
            $this->publish($hours, Tenant::findOrFail($hours->tenant_id));

            return $hours;
        });
    }

    public function delete(BusinessHours $bh): void
    {
        PbxMode::requireLocalManagement();

        DB::transaction(function () use ($bh) {
            $hours = BusinessHours::forTenant($bh->tenant_id)->lockForUpdate()->findOrFail($bh->id);
            $hours->enabled = false;
            $this->publish($hours, Tenant::findOrFail($hours->tenant_id));
            $hours->delete();
        });
    }

    public function listDayNight(string $tenantId): Collection
    {
        return DayNightMode::forTenant($tenantId)->orderBy('name')->get();
    }

    public function createDayNight(array $data): DayNightMode
    {
        return DayNightMode::create($data);
    }

    public function updateDayNight(DayNightMode $dnm, array $data): DayNightMode
    {
        $dnm->update($data);
        return $dnm;
    }

    public function toggleMode(DayNightMode $dnm): DayNightMode
    {
        $dnm->update(['mode' => $dnm->mode === 'day' ? 'night' : 'day']);
        return $dnm;
    }

    public function deleteDayNight(DayNightMode $dnm): void
    {
        $dnm->delete();
    }

    private function validate(array $data): array
    {
        $time = 'regex:/\\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\\z/';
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
                if (str_pad($slot['close_time'], 8, ':00') <= str_pad($slot['open_time'], 8, ':00')) {
                    $validator->errors()->add("schedule.{$index}.close_time", __('business_hours.interval'));
                }
            }
        });

        return $validator->validate();
    }

    private function publish(BusinessHours $hours, Tenant $tenant): void
    {
        $domain = $tenant->sipDomain();
        $xml = $hours->enabled && $hours->schedule !== [] ? $this->renderXml($hours, $domain) : null;
        $this->config->reconcileBusinessHoursDialplan($domain, $hours->id, $xml, $this->switch->reloadDialplan(...));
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
