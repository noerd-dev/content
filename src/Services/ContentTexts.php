<?php

declare(strict_types=1);

namespace Noerd\Content\Services;

use Illuminate\Support\Collection;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\LanguageMap;
use Noerd\Content\Support\TranslatableText;

/**
 * Every translatable text of a content, in reading order: its name, then the
 * translatable fields of every element and of the entries of its Content
 * Collections. Which fields those are comes from the element YAML and the
 * collection's row schema, so an element of any module is covered.
 */
class ContentTexts
{
    private const int MAX_DEPTH = 5;

    public function __construct(
        private readonly ContentCollectionService $collections,
        private readonly ContentTypeRegistry $types,
    ) {}

    /**
     * The names of the translatable fields among flattened field definitions.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>> field key => definition
     */
    public static function translatableFields(array $fields): array
    {
        $translatable = [];

        foreach (FieldHelper::flattenFields($fields) as $field) {
            $key = (string) preg_replace('/^\w+\./', '', (string) ($field['name'] ?? ''));

            if ($key !== '' && str_starts_with((string) ($field['type'] ?? ''), 'translatable')) {
                $translatable[$key] = $field;
            }
        }

        return $translatable;
    }

    /**
     * @return array<string, TranslatableText> by key, texts that say nothing left out
     */
    public function of(Content $content): array
    {
        $default = $this->types->languageSource((string) $content->type)->defaultFor((int) $content->tenant_id);
        $texts = [new TranslatableText(TranslatableText::CONTENT, (int) $content->getKey(), 'name', 'translatableText', LanguageMap::read($content->name, $default), 'Title', '', $content->name)];

        $elements = $content->elements()->get();
        $owned = $this->collections->ownedBy(TranslatableText::ELEMENT, $elements->pluck('id')->all());

        foreach ($elements as $element) {
            $definition = FieldHelper::getElementFields((string) $element->element_key);

            if ($definition === null) {
                continue;
            }

            $group = (string) ($definition['title'] ?? $element->element_key);
            $data = is_array($element->data) ? $element->data : [];

            array_push(
                $texts,
                ...$this->fieldsOf(TranslatableText::ELEMENT, (int) $element->id, $definition['fields'] ?? [], $data, $group, $default),
                ...$this->rowsOf($owned->get($element->id, collect()), $group, $default),
            );
        }

        return collect($texts)
            ->filter(fn(TranslatableText $text): bool => LanguageMap::hasText($text->source))
            ->keyBy(fn(TranslatableText $text): string => $text->key())
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $data
     * @return list<TranslatableText>
     */
    private function fieldsOf(string $ownerType, int $ownerId, array $fields, array $data, string $group, string $default): array
    {
        $texts = [];

        foreach (self::translatableFields($fields) as $key => $field) {
            $texts[] = new TranslatableText($ownerType, $ownerId, $key, (string) $field['type'], LanguageMap::read($data[$key] ?? null, $default), (string) ($field['label'] ?? $key), $group, $data[$key] ?? null);
        }

        return $texts;
    }

    /**
     * @param  Collection<int, ContentCollection>  $collections
     * @return list<TranslatableText>
     */
    private function rowsOf(Collection $collections, string $group, string $default, int $depth = 0): array
    {
        $texts = [];

        foreach ($collections as $collection) {
            $rows = $collection->rows->where('is_active', true);
            $nested = $depth < self::MAX_DEPTH ? $this->collections->ownedBy(TranslatableText::ROW, $rows->pluck('id')->all()) : collect();

            foreach ($rows as $row) {
                array_push(
                    $texts,
                    ...$this->fieldsOf(TranslatableText::ROW, (int) $row->id, $collection->fields ?? [], is_array($row->data) ? $row->data : [], $group, $default),
                    ...$this->rowsOf($nested->get($row->id, collect()), $group, $default, $depth + 1),
                );
            }
        }

        return $texts;
    }
}
