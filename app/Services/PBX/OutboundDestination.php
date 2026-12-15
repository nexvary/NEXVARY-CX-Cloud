<?php

namespace App\Services\PBX;

final class OutboundDestination
{
    public static function translate(string $dial, iterable $translations): string
    {
        foreach ($translations as $rule) {
            $pattern = NumberTranslationService::dialPattern($rule->pattern);
            abort_if($pattern === null, 403);
            $matched = @preg_match('~'.$pattern.'~', $dial, $groups);
            if ($matched === 0) {
                continue;
            }
            abort_unless($matched === 1 && preg_match(NumberTranslationService::REPLACEMENT_PATTERN, $rule->replace)
                && preg_match(NumberTranslationService::PREFIX_PATTERN, $rule->strip_prefix ?? '')
                && preg_match(NumberTranslationService::PREFIX_PATTERN, $rule->add_prefix ?? ''), 403);
            $value = preg_replace_callback('/\$([0-9])/', static fn ($m) => $groups[$m[1]] ?? '', $rule->replace);
            $strip = $rule->strip_prefix ?? '';
            if ($strip !== '' && str_starts_with($value, $strip)) {
                $value = substr($value, strlen($strip));
            }

            return ($rule->add_prefix ?? '').$value;
        }

        return $dial;
    }
}
