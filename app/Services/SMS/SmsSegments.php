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
        $parts = $units <= ($gsm ? 160 : 70) ? (int) ($units > 0) : (int) ceil($units / ($gsm ? 153 : 67));

        return ['encoding' => $gsm ? 'GSM-7' : 'Unicode', 'units' => $units, 'parts' => $parts, 'limit' => self::LIMIT];
    }
}
