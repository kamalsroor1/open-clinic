<?php

namespace App\Support;

/**
 * Egyptian mobile numbers arrive in many shapes:
 * 01099991234, +201099991234, 00201099991234, 0109 999 1234, 0109-999-1234, ٠١٠٩٩٩٩١٢٣٤ ...
 * normalize() turns all of them into 11 digits starting with 01.
 */
class Phone
{
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $digits = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $digits = preg_replace('/\D+/', '', $digits) ?? '';

        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return $digits === '' ? null : $digits;
    }

    /** Does the search text look like a phone number (enough digits)? */
    public static function looksLikePhone(string $q): bool
    {
        $n = self::normalize($q);

        return $n !== null && strlen($n) >= 6 && preg_match('/^[\d\s+\-٠-٩۰-۹]+$/u', trim($q)) === 1;
    }
}
