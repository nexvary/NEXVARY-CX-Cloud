<?php

namespace App\Services\PBX;

use App\Models\BusinessHours;
use App\Models\DayNightMode;
use DOMDocument;
use DOMElement;

class BusinessHoursDialplan
{
    public function renderDayNight(DayNightMode $profile, string $domain): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $extension = $this->node($include, 'extension', ['name' => "day-night-{$profile->id}"]);
        $entry = $this->entry($extension, $profile->id);
        $this->set($entry, 'nexvary_day_night_mode='.$profile->mode);
        $number = $profile->mode === 'day' ? $profile->day_destination : $profile->night_destination;
        $this->bridgeToExtension($entry, $number, $domain);

        return $this->xml($document);
    }

    public function render(BusinessHours $hours, string $domain): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $initial = $this->node($include, 'extension', ['name' => "schedule-{$hours->id}-timezone", 'continue' => 'true']);
        $entry = $this->entry($initial, $hours->id);
        $this->set($entry, 'nexvary_schedule_original_timezone=${timezone}', true);
        $this->set($entry, 'nexvary_schedule_original_offset=${tod_tz_offset}', true);
        $this->set($entry, "timezone={$hours->timezone}", true);
        $this->set($entry, 'tod_tz_offset=', true);

        foreach ($this->windows($hours) as $branch => [$open, $window]) {
            $this->route($include, $hours, $domain, $branch, $open, $window);
        }

        return $this->xml($document);
    }

    public function windows(BusinessHours $hours): array
    {
        $conditions = [];
        foreach ($hours->holidays ?? [] as $date) {
            [$year, $month, $day] = explode('-', $date);
            $conditions['holiday-'.$date] = [false, ['year' => $year, 'mon' => $month, 'mday' => $day]];
        }
        foreach ($hours->schedule ?? [] as $index => $slot) {
            $start = str_pad($slot['open_time'], 8, ':00');
            $end = str_pad($slot['close_time'], 8, ':00');
            if ($start > $end) {
                $conditions['window-'.$index] = [true, ['wday' => $slot['day'], 'time-of-day' => $start.'-23:59:59']];
                if ($end !== '00:00:00') {
                    $range = explode('-', $slot['day']);
                    foreach (range((int) $range[0], (int) end($range)) as $day) {
                        $conditions["window-$index-next-$day"] = [true, ['wday' => (string) ($day % 7 + 1),
                            'time-of-day' => '00:00:00-'.$this->lastOpenSecond($end)]];
                    }
                }
                continue;
            }
            $conditions['window-'.$index] = [true, [
                'wday' => $slot['day'],
                'time-of-day' => str_pad($slot['open_time'], 8, ':00').'-'.$this->lastOpenSecond($slot['close_time']),
            ]];
        }
        $conditions['closed'] = [false, []];

        return $conditions;
    }

    private function route(DOMElement $include, BusinessHours $hours, string $domain, string $branch, bool $open, array $window = []): void
    {
        $extension = $this->node($include, 'extension', ['name' => "schedule-{$hours->id}-{$branch}"]);
        $this->entry($extension, $hours->id);
        $match = $this->node($extension, 'condition', $window);
        $this->set($match, 'timezone=${nexvary_schedule_original_timezone}');
        $this->set($match, 'tod_tz_offset=${nexvary_schedule_original_offset}');
        $this->set($match, 'business_hours_active='.($open ? 'true' : 'false'));
        $number = $open ? $hours->open_destination : $hours->closed_destination;
        if (str_starts_with($number, 'Q:')) {
            $id = \App\Models\CallQueue::forTenant($hours->tenant_id)->where('enabled', true)
                ->where('extension', substr($number, 2))->value('id');
            abort_unless($id, 422);
            $this->node($match, 'action', ['application' => 'transfer', 'data' => "{$id} XML {$domain}"]);
            return;
        }
        $this->bridgeToExtension($match, $number, $domain);
    }

    private function bridgeToExtension(DOMElement $condition, string $number, string $domain): void
    {
        $this->node($condition, 'action', ['application' => 'bridge', 'data' => "user/{$number}@{$domain}"]);
        $this->node($condition, 'action', ['application' => 'hangup', 'data' => 'NORMAL_CLEARING']);
    }

    private function xml(DOMDocument $document): string
    {
        $xml = $document->saveXML();
        abort_if($xml === false, 422, __('business_hours.invalid_xml'));

        return $xml;
    }

    private function entry(DOMElement $extension, string $id): DOMElement
    {
        return $this->node($extension, 'condition', [
            'field' => 'destination_number', 'expression' => '\A'.preg_quote($id).'\z',
        ]);
    }

    private function set(DOMElement $condition, string $data, bool $inline = false): void
    {
        $attributes = $inline ? ['inline' => 'true'] : [];
        $this->node($condition, 'action', ['application' => 'set', 'data' => $data] + $attributes);
    }

    private function node(DOMElement $parent, string $tag, array $attributes): DOMElement
    {
        $child = $parent->appendChild($parent->ownerDocument->createElement($tag));
        foreach ($attributes as $name => $value) {
            $child->setAttribute($name, $value);
        }

        return $child;
    }

    private function lastOpenSecond(string $closing): string
    {
        [$hour, $minute, $second] = array_map('intval', explode(':', str_pad($closing, 8, ':00')));

        return gmdate('H:i:s', $hour * 3600 + $minute * 60 + $second - 1);
    }
}
