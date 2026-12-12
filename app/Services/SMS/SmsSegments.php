<?php

namespace App\Services\SMS;

final class SmsSegments
{
    public const LIMIT = 10;

    private const BASIC = '@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'."\n\r";
    private const EXTENSION = '^{}\\[~]|€'."\f";

    /** @return array{encoding: string, units: int, parts: int, limit: int} */
    public static function estimate(string $text): array
    {
        $units = 0;
        $gsm = true;
        foreach (mb_str_split($text, 1, 'UTF-8') as $char) {
            if (str_contains(self::BASIC, $char)) {
                $units++;
            } elseif (str_contains(self::EXTENSION, $char)) {
                $units += 2;
            } else {
                $gsm = false;
                $units = intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
                break;
            }
        }
        $parts = (int) ($units > 0);
        if ($units > ($gsm ? 160 : 70)) {
            // A GSM escape and a UTF-16 surrogate pair must fit inside one part.
            $capacity = $gsm ? 153 : 67;
            $used = 0;
            foreach (mb_str_split($text, 1, 'UTF-8') as $char) {
                $width = ($gsm ? str_contains(self::EXTENSION, $char) : mb_ord($char, 'UTF-8') > 0xffff) ? 2 : 1;
                if ($used + $width > $capacity) {
                    $parts++;
                    $used = 0;
                }
                $used += $width;
            }
        }

        return ['encoding' => $gsm ? 'GSM-7' : 'Unicode', 'units' => $units, 'parts' => $parts, 'limit' => self::LIMIT];
    }
}
