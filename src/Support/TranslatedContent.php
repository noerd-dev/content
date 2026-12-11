<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Illuminate\Support\Collection;
use Noerd\Content\Models\ContentTranslation;
use Noerd\Content\Services\ContentTexts;

/**
 * A content as it reads in one TRANSLATED language: hands the renderer and the
 * text extraction language maps that hold the original and, while it still
 * belongs to that original, the translation. Whatever else a map holds in the
 * language (written before it became a translated one) does not count.
 */
final readonly class TranslatedContent
{
    /**
     * @param  Collection<string, ContentTranslation>  $translations  by TranslatableText key, of this language
     */
    public function __construct(
        private string $language,
        private string $default,
        private Collection $translations,
    ) {}

    /**
     * The language map of one text for the reader.
     *
     * @return array<string, string>
     */
    public function map(string $ownerType, int $ownerId, string $field, mixed $stored): array
    {
        $source = LanguageMap::read($stored, $this->default);
        $translation = $this->translations->get(TranslatableText::keyOf($ownerType, $ownerId, $field));

        return $translation !== null && $translation->source_hash === TranslatableText::hashOf($source)
            ? [$this->default => $source, $this->language => (string) $translation->text]
            : [$this->default => $source];
    }

    /**
     * The data of an element or an entry with its translatable fields replaced.
     *
     * @param  array<int, array<string, mixed>>  $fields  the field definitions
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function apply(string $ownerType, int $ownerId, array $fields, array $data): array
    {
        foreach (array_keys(ContentTexts::translatableFields($fields)) as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $this->map($ownerType, $ownerId, $key, $data[$key]);
            }
        }

        return $data;
    }
}
