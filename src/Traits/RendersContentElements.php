<?php

declare(strict_types=1);

namespace Noerd\Content\Traits;

use Illuminate\Database\Eloquent\Model;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Services\ContentTranslations;
use Noerd\Content\Support\ContentLanguageCodes;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\ElementDirectories;
use Noerd\Content\Support\MediaValues;
use Noerd\Content\Support\RichTextValues;
use Noerd\Content\Support\TranslatableText;

/**
 * Prepares the elements of a content (or of a record with an `elements()`
 * relation) for rendering: every element's data localized into the reader's
 * language — falling back to the default language of the content type's own
 * languages —, image fields resolved to their delivery URL, rich text
 * sanitized and the entries of its Content Collections merged in under their
 * field. The element templates print what they get.
 */
trait RendersContentElements
{
    /**
     * The default language of the content being rendered — the fallback of a
     * value that has not been translated into the reader's language yet.
     */
    protected ?string $localizationFallback = null;

    /**
     * @return list<array{id: int, key: string, data: object}>
     */
    public function processPageElements(?Model $page, string $selectedLanguage): array
    {
        $elements = [];

        if (! $page || ! method_exists($page, 'elements')) {
            return $elements;
        }

        $this->localizationFallback = $this->defaultLanguageOf($page);
        $pageElements = $page->elements;
        $service = app(ContentCollectionService::class);

        // A language nobody writes in: its texts come from the translations.
        $translated = app(ContentTranslations::class)->reader($page, $selectedLanguage);
        $translateRow = $translated === null ? null : fn(ContentCollectionRow $row, array $fields, array $data): array => $translated->apply(TranslatableText::ROW, (int) $row->id, $fields, $data);

        // The Content Collections of every element of the page, one query.
        $collectionsByOwner = $service->ownedBy('content_element', $pageElements->pluck('id')->all());

        foreach ($pageElements as $pageElement) {
            $elementKey = (string) ($pageElement->element_key ?? '');

            if (mb_trim($elementKey) === '') {
                $elementKey = $this->defaultElementKey();
            }

            if ($elementKey === null) {
                continue;
            }

            $rawData = $this->decodeElementData($pageElement->data);

            if ($translated !== null) {
                $rawData = $translated->apply(TranslatableText::ELEMENT, (int) $pageElement->id, FieldHelper::getElementFields($elementKey)['fields'] ?? [], $rawData);
            }

            foreach ($collectionsByOwner->get($pageElement->id, collect()) as $collection) {
                $rawData[(string) $collection->owner_field] = $service->rowsData($collection, prepare: $translateRow);
            }

            // Image fields hold the media id; the URL is resolved on the way
            // out, so a file that moved in the library still renders. Rich text
            // is printed raw by the element templates and is sanitized here,
            // whatever wrote it.
            $data = RichTextValues::sanitizeElement($elementKey, MediaValues::resolveElement(
                $elementKey,
                $this->blankUntranslated($elementKey, $this->localizeElementData($rawData, $selectedLanguage)),
            ));

            $elements[] = [
                'id' => $pageElement->id,
                'key' => $elementKey,
                'data' => (object) $data,
            ];
        }

        $this->localizationFallback = null;

        return $elements;
    }

    /**
     * Element key → Livewire component name. A module's elements are mounted
     * through the Livewire namespace that owns its components folder
     * (`content::elements.rich-text`) — modules register no bare component
     * names. An element in a folder no namespace owns (the project's
     * resources/views/components, `content.elements_path`) keeps its bare
     * name (`elements.text-block`), which Livewire resolves there itself.
     *
     * @return array<string, string>
     */
    public function getComponentMapping(): array
    {
        $mapping = [];
        $bladeFiles = [];

        foreach ($this->customElementPaths() as $customElementsPath) {
            if (is_dir(base_path($customElementsPath))) {
                $bladeFiles = array_merge($bladeFiles, glob(base_path($customElementsPath . '/*.blade.php')) ?: []);
            }
        }

        $uniqueFiles = [];
        foreach (array_merge(ElementDirectories::files('*.blade.php'), $bladeFiles) as $filePath) {
            $uniqueFiles[basename($filePath, '.blade.php')] = $filePath;
        }

        $namespaces = ElementDirectories::livewireNamespacesByPath();

        foreach ($uniqueFiles as $fileName => $filePath) {
            $elementKey = str_replace('-', '_', $fileName);
            $componentsDir = realpath(dirname($filePath, 2)) ?: dirname($filePath, 2);
            $prefix = isset($namespaces[$componentsDir]) ? $namespaces[$componentsDir] . '::' : '';

            $mapping[$elementKey] = $prefix . 'elements.' . $fileName;
        }

        return $mapping;
    }

    /**
     * The element key of a row stored without one — none: such a row is left
     * out. The website renders a fallback element instead.
     */
    protected function defaultElementKey(): ?string
    {
        return null;
    }

    /**
     * Further element folders relative to the project root.
     *
     * @return list<string>
     */
    protected function customElementPaths(): array
    {
        $path = config('content.elements_path');

        return is_string($path) && $path !== '' ? [$path] : [];
    }

    /**
     * Element data is normally an array (the model casts the JSON column), but
     * historic writes pushed an already encoded string through that cast, which
     * stored the JSON wrapped in JSON. Unwrap every layer so such a row renders
     * empty instead of taking the whole page down with a TypeError.
     *
     * @return array<string, mixed>
     */
    protected function decodeElementData(mixed $data): array
    {
        if (is_array($data)) {
            return $data;
        }

        for ($depth = 0; is_string($data) && $depth < 3; $depth++) {
            $data = json_decode($data, true);
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function localizeElementData(array $data, string $selectedLanguage): array
    {
        return $this->localizeArray($data, $selectedLanguage);
    }

    /**
     * A translatable field nobody filled in is an EMPTY map, which
     * localizeArray() cannot tell from an empty list — the templates print
     * text there, so it is an empty text.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function blankUntranslated(string $elementKey, array $data): array
    {
        foreach (FieldHelper::flattenFields(FieldHelper::getElementFields($elementKey)['fields'] ?? []) as $field) {
            $key = (string) preg_replace('/^\w+\./', '', (string) ($field['name'] ?? ''));

            if (str_starts_with((string) ($field['type'] ?? ''), 'translatable') && ($data[$key] ?? null) === []) {
                $data[$key] = '';
            }
        }

        return $data;
    }

    /**
     * Recursively pick the reader's language out of every language map.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function localizeArray(array $data, string $language): array
    {
        $localized = [];
        $fallbackLanguage = $this->localizationFallback ?? $this->fallbackLanguage();

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($this->isTranslatableArray($value)) {
                    $resolved = $this->translationOf($value, $language, $fallbackLanguage);
                    if (is_array($resolved)) {
                        $resolved = $this->translationOf($resolved, $language, $fallbackLanguage);
                    }
                    $localized[$key] = is_string($resolved) ? $resolved : '';
                } else {
                    $localized[$key] = $this->localizeArray($value, $language);
                }
            } else {
                $localized[$key] = $value;
            }
        }

        return $localized;
    }

    /**
     * The value of a language map for the reader: their language, else the
     * fallback language, else the first one that has any.
     *
     * @param  array<array-key, mixed>  $map
     */
    protected function translationOf(array $map, string $language, string $fallbackLanguage): mixed
    {
        foreach ([$map[$language] ?? null, $map[$fallbackLanguage] ?? null, ...array_values($map)] as $value) {
            if ($this->isTranslated($value)) {
                return $value;
            }
        }

        return reset($map);
    }

    /**
     * Whether a value of a language map counts as a translation. On the
     * website an empty text does: an editor may leave a language blank.
     */
    protected function isTranslated(mixed $value): bool
    {
        return $value !== null;
    }

    /**
     * The fallback language of data that belongs to no rendered content.
     */
    protected function fallbackLanguage(): string
    {
        return ContentLanguageCodes::active()[0] ?? ContentLanguageCodes::FALLBACK[0];
    }

    /**
     * Whether an array is a language map — derived from the configured
     * languages, so a tenant-added language is recognised without touching
     * the framework.
     *
     * @param  array<array-key, mixed>  $array
     */
    protected function isTranslatableArray(array $array): bool
    {
        return ContentLanguageCodes::isLanguageMap($array);
    }

    /**
     * The default language of a rendered record's own languages: the content
     * languages of a message or an intranet page, the website languages of a
     * website page.
     */
    protected function defaultLanguageOf(Model $record): ?string
    {
        $type = match (true) {
            $record instanceof Content => $record->type,
            method_exists($record, 'contentType') => $record::contentType(),
            default => $record->content?->type ?? null,
        };
        $tenantId = (int) ($record->tenant_id ?? 0);

        if (! is_string($type) || $tenantId === 0) {
            return null;
        }

        return app(ContentTypeRegistry::class)->languageSource($type)->defaultFor($tenantId);
    }
}
