<?php

namespace App\Support;

/** Cleans free-text search input and turns it into safe LIKE patterns. */
final class SearchTerm
{
    public const MAX_LENGTH = 100;

    public const MAX_WORDS = 5;

    /** Strips control characters, collapses whitespace and caps the length. Empty becomes null. */
    public static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        $value = trim(mb_substr(trim($value), 0, self::MAX_LENGTH));

        return $value === '' ? null : $value;
    }

    /**
     * The words of an already cleaned term, at most MAX_WORDS of them.
     *
     * @return list<string>
     */
    public static function words(?string $cleaned): array
    {
        if ($cleaned === null) {
            return [];
        }

        return array_slice(explode(' ', $cleaned), 0, self::MAX_WORDS);
    }

    /** A LIKE pattern that matches the word anywhere, with %, _ and \ taken literally. */
    public static function like(string $word): string
    {
        return '%'.addcslashes($word, '\\%_').'%';
    }
}
