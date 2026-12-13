<?php

namespace App\Support;

/**
 * Loose Arabic matching for names: أ/إ/آ -> ا, ى -> ي, ة -> ه, no tashkeel.
 * The same rules exist in SQL as ArabicText::sql() so search works in the database.
 */
class ArabicText
{
    private const MARKS = "\u{064B}\u{064C}\u{064D}\u{064E}\u{064F}\u{0650}\u{0651}\u{0652}\u{0640}";

    public static function normalize(string $text): string
    {
        $text = str_replace(mb_str_split(self::MARKS), '', $text);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** Postgres expression that normalizes a column the same way. */
    public static function sql(string $column): string
    {
        // translate() drops characters that have no counterpart, so the marks are removed.
        return "regexp_replace(translate({$column}, 'أإآٱىة".self::MARKS."', 'اااايه'), '\\s+', ' ', 'g')";
    }
}
