<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

/**
 * Reading the language maps texts are stored as (`{"de": "…", "en": "…"}`).
 */
final class LanguageMap
{
    /**
     * Whether a text says anything: the editor stores an empty paragraph for
     * every language somebody looked at.
     */
    public static function hasText(string $text): bool
    {
        return mb_trim(html_entity_decode(strip_tags($text, '<hr><img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }

    /**
     * The text in the first of the given languages that has one, else the
     * first one there is; a plain string is the text itself.
     */
    public static function read(mixed $value, string ...$languages): string
    {
        if (! is_array($value)) {
            return is_scalar($value) && ! is_bool($value) ? (string) $value : '';
        }

        foreach ([...array_map(fn(string $language): mixed => $value[$language] ?? null, $languages), ...array_values($value)] as $text) {
            if (is_string($text) && self::hasText($text)) {
                return $text;
            }
        }

        return '';
    }
}
