<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Services\ContentTranslations;

/**
 * The readable text of a content as Markdown: the name as a heading, then the
 * text fields of every element in order. Which fields are text comes from the
 * element YAML, so any element — of any module — is read without knowing it.
 *
 * The entries of an element's Content Collections follow its fields as a
 * list, one line per entry (a work day of a shift plan: "- Monday · 08:00 ·
 * 16:00"). plainText() is the same without Markdown — the text of a push
 * message or an SMS.
 *
 * Translatable values are read in the given language — from the translations
 * for a language nobody writes in —, else in the default language of the
 * content type's own languages, else in the first filled one.
 * Rich text keeps its headings (h1–h3 → `#`), so a
 * chunker can split along them. Runs headless: the tenant comes from the content.
 */
final class ContentText
{
    /** @var array<int, string> */
    public const TEXT_FIELD_TYPES = [
        'text',
        'textarea',
        'richText',
        'translatableText',
        'translatableTextarea',
        'translatableRichText',
    ];

    /** @var array<int, string> */
    private const RICH_TEXT_TYPES = ['richText', 'translatableRichText'];

    /**
     * @param  bool  $withName  false leaves the name out — for a caller that
     *                          carries the title on its own (a search index)
     * @param  string|null  $language  the reader's language; a language the type
     *                                 does not offer reads the default one
     */
    public static function markdown(Content $content, bool $withName = true, ?string $language = null): string
    {
        // The type's own languages — the content languages of a message, the
        // website languages of a website page.
        $source = app(ContentTypeRegistry::class)->languageSource((string) $content->type);
        $language = $source->resolveFor((int) $content->tenant_id, $language);
        $default = $source->defaultFor((int) $content->tenant_id);
        $translated = app(ContentTranslations::class)->reader($content, $language);
        $parts = [];

        $name = $withName ? $content->localizedName($language) : '';
        if ($name !== '') {
            $parts[] = '# ' . $name;
        }

        $elements = $content->relationLoaded('elements') ? $content->elements : $content->elements()->get();

        foreach ($elements as $element) {
            $text = self::elementText($element, $language, $default, $translated);

            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return mb_trim(implode("\n\n", $parts));
    }

    /**
     * The readable text without Markdown: headings become plain lines, list
     * entries keep their dash.
     */
    public static function plainText(Content $content, ?string $language = null, bool $withName = false): string
    {
        $markdown = self::markdown($content, $withName, $language);
        $text = preg_replace('/^#{1,6}\s+/m', '', $markdown) ?? $markdown;

        return mb_trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    /**
     * The text of one element.
     *
     * @param  string|null  $default  the language a text missing in `$language` is read in
     * @param  TranslatedContent|null  $translated  the translations, for a language nobody writes in
     */
    public static function elementText(ContentElement $element, string $language, ?string $default = null, ?TranslatedContent $translated = null): string
    {
        $definition = FieldHelper::getElementFields((string) $element->element_key);
        $data = is_array($element->data) ? $element->data : [];

        if (! $definition) {
            return '';
        }

        $data = $translated?->apply(TranslatableText::ELEMENT, (int) $element->getKey(), $definition['fields'] ?? [], $data) ?? $data;
        $parts = [];

        foreach (FieldHelper::flattenFields($definition['fields'] ?? []) as $field) {
            $type = (string) ($field['type'] ?? '');

            if (! in_array($type, self::TEXT_FIELD_TYPES, true) && $type !== ContentCollectionService::FIELD_TYPE) {
                continue;
            }

            $key = preg_replace('/^\w+\./', '', (string) ($field['name'] ?? ''));

            if ($type === ContentCollectionService::FIELD_TYPE) {
                $parts[] = self::collectionText($element, (string) $key, $language, $default, $translated);

                continue;
            }

            $value = LanguageMap::read($data[$key] ?? null, ...array_filter([$language, $default]));

            if ($value === '') {
                continue;
            }

            $parts[] = in_array($type, self::RICH_TEXT_TYPES, true) ? self::htmlToMarkdown($value) : mb_trim($value);
        }

        return mb_trim(implode("\n\n", array_filter($parts, fn(string $part): bool => $part !== '')));
    }

    /**
     * The entries of the element's collection of $field, one line each: the
     * text values of the row schema, joined.
     */
    private static function collectionText(ContentElement $element, string $field, string $language, ?string $default, ?TranslatedContent $translated): string
    {
        $collection = app(ContentCollectionService::class)->find($element, $field);

        if ($collection === null) {
            return '';
        }

        $rowFields = array_filter(
            FieldHelper::flattenFields($collection->fields ?? []),
            fn(array $rowField): bool => in_array((string) ($rowField['type'] ?? ''), [...self::TEXT_FIELD_TYPES, 'date', 'time', 'number', 'select'], true),
        );
        $lines = [];

        foreach ($collection->rows()->acrossTenants()->where('is_active', true)->get() as $row) {
            $data = is_array($row->data) ? $row->data : [];
            $data = $translated?->apply(TranslatableText::ROW, (int) $row->getKey(), $collection->fields ?? [], $data) ?? $data;
            $values = [];

            foreach ($rowFields as $rowField) {
                $key = preg_replace('/^\w+\./', '', (string) ($rowField['name'] ?? ''));
                $value = LanguageMap::read($data[$key] ?? null, ...array_filter([$language, $default]));
                $value = in_array((string) ($rowField['type'] ?? ''), self::RICH_TEXT_TYPES, true) ? self::htmlToMarkdown($value) : mb_trim($value);

                if ($value !== '') {
                    $values[] = $value;
                }
            }

            if ($values !== []) {
                $lines[] = '- ' . implode(' · ', $values);
            }
        }

        return implode("\n", $lines);
    }

    private static function htmlToMarkdown(string $html): string
    {
        $text = preg_replace_callback(
            '#<h([1-6])[^>]*>(.*?)</h\1>#is',
            fn(array $match): string => "\n\n" . str_repeat('#', min((int) $match[1] + 1, 4)) . ' ' . mb_trim(strip_tags($match[2])) . "\n\n",
            $html,
        ) ?? $html;

        $text = preg_replace('#<li[^>]*>#i', "\n- ", $text) ?? $text;
        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</(p|div|ul|ol|blockquote)>#i', "\n\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return mb_trim($text);
    }
}
