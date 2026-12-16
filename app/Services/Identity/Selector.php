<?php

namespace App\Services\Identity;

use DomainException;

/** Pure evaluation. Context keys must come from authenticated server data. */
final class Selector
{
    public const SCOPES = ['platform', 'tenant', 'organization', 'user', 'extension', 'group',
        'department', 'route', 'gateway', 'queue', 'agent', 'ring', 'countryGroup', 'country', 'prefix'];

    public static function number(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A\+[1-9][0-9]{6,14}\z/', $value) === 1;
    }

    public static function state(array $item, int $now): string
    {
        return $item['expires'] <= $now ? 'expired' : $item['state'];
    }

    public static function eligible(array $item, array $context, int $now): bool
    {
        return self::state($item, $now) === 'active' && self::number($item['number'])
            && $item['tenant'] === $context['tenant']
            && isset($item['bindings'][$context['gateway']])
            && hash_equals($item['bindings'][$context['gateway']], $context['binding'])
            && in_array($context['route'], $item['routes'], true)
            && (in_array($context['extension'], $item['lines'], true)
                || (isset($context['group']) && in_array($context['group'], $item['groups'], true)));
    }

    public static function matches(array $conditions, array $context): bool
    {
        foreach ($conditions as $key => $value) {
            if (!in_array($key, self::SCOPES, true) || !is_string($value) || $value === '') {
                return false;
            }
            if ($key === 'prefix') {
                if (!preg_match('/^[1-9][0-9]{0,14}$/D', $value)
                    || !str_starts_with(ltrim($context['destination'], '+'), $value)) {
                    return false;
                }
            } elseif (in_array($key,['agent','queue','ring'],true) && is_array($context[$key] ?? null)) {
                if (!in_array($value,$context[$key],true)) {
                    return false;
                }
            } elseif (($context[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    /** Lowest priority number wins. A tie, stale rule or explicit miss never falls through. */
    public static function choose(array $pool, array $rules, array $context, string $choice, bool $private, int $now): array
    {
        $hits = array_values(array_filter($rules, static fn ($r) => $r['enabled'] && self::matches($r['conditions'], $context)));
        usort($hits, static fn ($a, $b) => $a['priority'] <=> $b['priority']);
        if (isset($hits[1]) && $hits[0]['priority'] === $hits[1]['priority']) {
            throw new DomainException('conflict');
        }
        $rule = $hits[0] ?? null;
        $id = $choice === 'route' ? ($rule['identity'] ?? null) : $choice;
        if (in_array($choice, ['default', 'company', 'extension'], true)) {
            $matches = array_keys(array_filter($pool, static fn ($item) =>
                ($item['kind'] === $choice && self::eligible($item, $context, $now))));
            if (count($matches) !== 1) {
                throw new DomainException('ambiguous');
            }
            $id = $matches[0];
        }
        if (!$id || !isset($pool[$id]) || !self::eligible($pool[$id], $context, $now)
            || ($rule && $rule['identity'] !== $id)) {
            throw new DomainException('unauthorized');
        }
        $privacy = $context['privacy'] ?? 'disabled';
        if (!in_array($privacy, ['disabled', 'required', 'optional'], true)
            || ($private && ($privacy === 'disabled' || !$pool[$id]['private']))
            || (!$private && $privacy === 'required')) {
            throw new DomainException('privacy');
        }

        return ['id' => $id, 'rule' => $rule['id'] ?? null, 'number' => $pool[$id]['number']];
    }
}
