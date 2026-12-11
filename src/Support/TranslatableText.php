<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

/**
 * One text of a content that can be translated: the content's name, a
 * translatable field of an element or of a Content Collection entry.
 */
final readonly class TranslatableText
{
    /** `ownerType` of the content's own name; the others are keys of ContentCollectionOwners. */
    public const string CONTENT = 'content';

    public const string ELEMENT = 'content_element';

    public const string ROW = 'content_collection_row';

    /**
     * @param  string  $type  the field type (`translatableText`, `translatableTextarea`, `translatableRichText`)
     * @param  string  $source  the original in the default language
     * @param  string  $group  what the text belongs to, for a person (the element's title)
     * @param  mixed  $stored  the stored value — a language map
     */
    public function __construct(
        public string $ownerType,
        public int $ownerId,
        public string $field,
        public string $type,
        public string $source,
        public string $label = '',
        public string $group = '',
        public mixed $stored = null,
    ) {}

    public static function keyOf(string $ownerType, int $ownerId, string $field): string
    {
        return "{$ownerType}:{$ownerId}:{$field}";
    }

    public static function hashOf(string $source): string
    {
        return hash('sha256', mb_trim($source));
    }

    public function key(): string
    {
        return self::keyOf($this->ownerType, $this->ownerId, $this->field);
    }

    public function hash(): string
    {
        return self::hashOf($this->source);
    }

    /**
     * HTML (the running text, the text of an info box) — everything else is
     * plain text or Markdown.
     */
    public function isRichText(): bool
    {
        return $this->type === 'translatableRichText';
    }

    /**
     * A text without a single letter (a time, a number) reads the same in
     * every language.
     */
    public function needsTranslator(): bool
    {
        return preg_match('/\p{L}/u', html_entity_decode(strip_tags($this->source), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1;
    }

    /**
     * What somebody wrote by hand in that language before it became a
     * translated one — null when there is nothing.
     */
    public function writtenIn(string $language): ?string
    {
        $text = is_array($this->stored) ? ($this->stored[$language] ?? null) : null;

        return is_string($text) && LanguageMap::hasText($text) ? $text : null;
    }
}
