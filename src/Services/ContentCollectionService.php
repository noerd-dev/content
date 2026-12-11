<?php

declare(strict_types=1);

namespace Noerd\Content\Services;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Noerd\Content\Contracts\OwnsContentCollections;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Support\ContentCollectionOwners;
use Noerd\Content\Support\MediaValues;
use Noerd\Content\Support\RichTextValues;
use Noerd\Support\TenantContext;

/**
 * Content Collections: the repeatable entries of an `elementCollection` field
 * (an element with five work days, the slides of a slider, the services of a
 * website collection entry). Each owner + field has at most one collection;
 * its row schema is copied from the owner's SERVER-SIDE definition when it is
 * created — never taken from the browser.
 *
 * Every method names the owner's tenant itself, so headless callers (copies,
 * imports, the renderer) work without a context.
 */
class ContentCollectionService
{
    public const FIELD_TYPE = 'elementCollection';

    private const MAX_DEPTH = 5;

    public function __construct(private readonly ContentCollectionOwners $owners) {}

    /**
     * The `elementCollection` field named $field among flattened fields.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, mixed>|null
     */
    public static function collectionFieldIn(array $fields, string $field): ?array
    {
        $field = self::fieldName($field);

        foreach ($fields as $candidate) {
            $name = preg_replace('/^(detailData|model|page)\./', '', (string) ($candidate['name'] ?? ''));

            if ($name === $field && ($candidate['type'] ?? null) === self::FIELD_TYPE) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Strip the "detailData." prefix field paths carry in stored definitions.
     */
    public static function fieldName(string $field): string
    {
        return (string) preg_replace('/^(detailData|model|page)\./', '', $field);
    }

    /**
     * The collection of the owner's field, created on demand from the owner's
     * definition. Null when the owner's type is not registered or it declares
     * no such field.
     */
    public function ensure(Model&OwnsContentCollections $owner, string $field): ?ContentCollection
    {
        $field = self::fieldName($field);
        $existing = $this->find($owner, $field);

        if ($existing !== null) {
            return $existing;
        }

        $ownerType = $this->owners->keyFor($owner);
        $definition = $owner->contentCollectionField($field);

        if ($ownerType === null || $definition === null || ! $owner->getKey()) {
            return null;
        }

        $tenantId = $owner->contentCollectionTenantId();

        return TenantContext::run($tenantId, fn(): ContentCollection => ContentCollection::query()->create([
            'tenant_id' => $tenantId,
            'owner_type' => $ownerType,
            'owner_id' => $owner->getKey(),
            'owner_field' => $field,
            'name' => $this->displayName((string) ($definition['label'] ?? $field), $owner->contentCollectionOwnerName()),
            'fields' => $this->normalizeRowFields(is_array($definition['fields'] ?? null) ? $definition['fields'] : []),
        ]));
    }

    /**
     * The existing collection of the owner's field.
     */
    public function find(Model $owner, string $field): ?ContentCollection
    {
        $ownerType = $this->owners->keyFor($owner);

        if ($ownerType === null || ! $owner->getKey()) {
            return null;
        }

        return ContentCollection::query()->acrossTenants()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $owner->getKey())
            ->where('owner_field', self::fieldName($field))
            ->first();
    }

    /**
     * Every collection the given owners of one type own, with their rows,
     * grouped by owner id — one query for a whole page of elements.
     *
     * @param  array<int, int|string>  $ownerIds
     * @return SupportCollection<int|string, SupportCollection<int, ContentCollection>>
     */
    public function ownedBy(string $ownerType, array $ownerIds): SupportCollection
    {
        if ($ownerIds === []) {
            return collect();
        }

        return ContentCollection::query()->acrossTenants()
            ->where('owner_type', $ownerType)
            ->whereIn('owner_id', $ownerIds)
            ->with(['rows' => fn($query) => $query->acrossTenants()])
            ->get()
            ->groupBy('owner_id');
    }

    /**
     * The number of entries of the owner's field.
     */
    public function count(Model $owner, string $field): int
    {
        return (int) ($this->find($owner, $field)?->rows()->acrossTenants()->count() ?? 0);
    }

    /**
     * The data of the owner's collections, keyed by field: what a renderer or
     * a template reads instead of an inline repeater. Only active rows; image
     * fields resolved to their URL, rich text sanitized, nested collections
     * merged in under their field.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function entriesOf(Model $owner): array
    {
        $ownerType = $this->owners->keyFor($owner);

        if ($ownerType === null || ! $owner->getKey()) {
            return [];
        }

        $entries = [];

        foreach ($this->ownedBy($ownerType, [$owner->getKey()])->get($owner->getKey(), collect()) as $collection) {
            $entries[(string) $collection->owner_field] = $this->rowsData($collection);
        }

        return $entries;
    }

    /**
     * The active rows of a collection as plain data (see entriesOf()).
     * `$prepare` gets every row with the row schema and its stored data, and
     * answers the data to use (the renderer puts translations in).
     *
     * @param  (Closure(ContentCollectionRow, array<int, array<string, mixed>>, array<string, mixed>): array<string, mixed>)|null  $prepare
     * @return list<array<string, mixed>>
     */
    public function rowsData(ContentCollection $collection, int $depth = 0, ?Closure $prepare = null): array
    {
        $rowFields = $collection->fields ?? [];
        $rows = $collection->relationLoaded('rows') ? $collection->rows : $collection->rows()->acrossTenants()->get();
        $nested = $depth < self::MAX_DEPTH
            ? $this->ownedBy('content_collection_row', $rows->pluck('id')->all())
            : collect();

        return $rows
            ->filter(fn(ContentCollectionRow $row): bool => (bool) $row->is_active)
            ->map(function (ContentCollectionRow $row) use ($rowFields, $nested, $depth, $prepare): array {
                $stored = is_array($row->data) ? $row->data : [];
                $data = RichTextValues::sanitize(MediaValues::resolve($prepare === null ? $stored : $prepare($row, $rowFields, $stored), $rowFields), $rowFields);

                foreach ($nested->get($row->id, collect()) as $child) {
                    $data[(string) $child->owner_field] = $this->rowsData($child, $depth + 1, $prepare);
                }

                return $data;
            })
            ->values()
            ->all();
    }

    /**
     * Add the given items as rows of the owner's (new) collection. Idempotent:
     * a collection that holds rows already is left untouched.
     *
     * @param  array<int, mixed>  $items
     */
    public function importItems(Model&OwnsContentCollections $owner, string $field, array $items): ?ContentCollection
    {
        $collection = $this->ensure($owner, $field);

        if ($collection === null || $collection->rows()->acrossTenants()->exists()) {
            return $collection;
        }

        TenantContext::run((int) $collection->tenant_id, function () use ($collection, $items): void {
            foreach (array_values($items) as $sort => $item) {
                ContentCollectionRow::query()->create([
                    'tenant_id' => $collection->tenant_id,
                    'content_collection_id' => $collection->id,
                    'sort' => $sort,
                    'is_active' => true,
                    'data' => is_array($item) ? $item : ['text' => $item],
                ]);
            }
        });

        return $collection;
    }

    /**
     * Store a row of the collection from a form: only the fields of the row
     * schema are taken, rich text is sanitized. An id only addresses a row OF
     * THIS collection — an id that does not resolve stores nothing.
     *
     * @param  array<string, mixed>  $detailData
     */
    public function persistRow(ContentCollection $collection, array $detailData, ?int $rowId): ?ContentCollectionRow
    {
        $fields = $collection->fields ?? [];
        $data = [];

        foreach ($fields as $field) {
            $key = self::fieldName((string) ($field['name'] ?? ''));

            if ($key !== '' && ($field['type'] ?? null) !== self::FIELD_TYPE && array_key_exists($key, $detailData)) {
                $data[$key] = $detailData[$key];
            }
        }

        $attributes = [
            'data' => RichTextValues::sanitize($data, $fields),
            'is_active' => (bool) ($detailData['is_active'] ?? true),
        ];

        return TenantContext::run((int) $collection->tenant_id, function () use ($collection, $attributes, $detailData, $rowId): ?ContentCollectionRow {
            if ($rowId !== null) {
                $row = $collection->rows()->whereKey($rowId)->first();

                if (! $row instanceof ContentCollectionRow) {
                    return null;
                }

                $row->fill($attributes + ['sort' => (int) ($detailData['sort'] ?? $row->sort)])->save();

                return $row;
            }

            return ContentCollectionRow::query()->create($attributes + [
                'tenant_id' => $collection->tenant_id,
                'content_collection_id' => $collection->getKey(),
                'sort' => (int) ($collection->rows()->max('sort') ?? -1) + 1,
            ]);
        });
    }

    /**
     * Insert a copy of the row directly after the original, with copies of
     * the collections it owns.
     */
    public function duplicateRow(ContentCollectionRow $row): ContentCollectionRow
    {
        return TenantContext::run((int) $row->tenant_id, fn(): ContentCollectionRow => DB::transaction(function () use ($row): ContentCollectionRow {
            ContentCollectionRow::query()
                ->where('content_collection_id', $row->content_collection_id)
                ->where('sort', '>', $row->sort)
                ->increment('sort');

            $copy = $row->replicate(['id']);
            $copy->sort = $row->sort + 1;
            $copy->save();

            $this->copyOwned($row, $copy);

            return $copy;
        }));
    }

    /**
     * Give $to copies of every collection $from owns, with copies of their
     * rows (and of the collections those rows own). Idempotent: a field the
     * copy owns a collection for already is skipped. A copy never shares —
     * and later deletes — the original's entries.
     */
    public function copyOwned(Model $from, Model $to, int $depth = 0): void
    {
        $ownerType = $this->owners->keyFor($from);

        if ($depth > self::MAX_DEPTH || $ownerType === null || ! $from->getKey() || ! $to->getKey()) {
            return;
        }

        foreach ($this->ownedBy($ownerType, [$from->getKey()])->get($from->getKey(), collect()) as $collection) {
            $this->copyCollection($collection, $ownerType, $to, $depth);
        }
    }

    /**
     * Copy the collections of the elements of one content onto the elements
     * of another, matched by their position (a copied page, a copied record).
     */
    public function copyElementCollections(Model $fromContent, Model $toContent): void
    {
        if (! method_exists($fromContent, 'elements') || ! method_exists($toContent, 'elements')) {
            return;
        }

        $fromElements = $fromContent->elements()->reorder()->orderBy('sort')->orderBy('id')->get()->values();
        $toElements = $toContent->elements()->reorder()->orderBy('sort')->orderBy('id')->get()->values();

        foreach ($fromElements as $index => $element) {
            $target = $toElements->get($index);

            if ($target !== null) {
                $this->copyOwned($element, $target);
            }
        }
    }

    /**
     * Delete every collection the owner owns — through the models, so the
     * collections of their rows go as well.
     */
    public function deleteOwned(Model $owner): void
    {
        $ownerType = $this->owners->keyFor($owner);

        if ($ownerType === null || ! $owner->getKey()) {
            return;
        }

        ContentCollection::query()->acrossTenants()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $owner->getKey())
            ->get()
            ->each
            ->delete();
    }

    /**
     * The resolved definition of a collection's row editor (title, fields).
     *
     * @return array{title: string, titleList: string, key: string, description: string, hasPage: bool, fields: array<int, array<string, mixed>>}
     */
    public function schemaFor(ContentCollection $collection): array
    {
        return [
            'title' => (string) $collection->name,
            'titleList' => (string) $collection->name,
            'key' => 'content_collection_' . $collection->getKey(),
            'description' => '',
            'hasPage' => false,
            'fields' => $collection->fields ?? [],
        ];
    }

    /**
     * Human-readable name of a collection, e.g. "Work days Shift plan": the
     * field label (up to a dash) and the owner's name.
     */
    public function displayName(string $fieldLabel, string $ownerName): string
    {
        $label = mb_trim((string) (preg_split('/[—–-]/u', $fieldLabel)[0] ?? $fieldLabel));

        return mb_trim($label . ' ' . $ownerName);
    }

    private function copyCollection(ContentCollection $collection, string $ownerType, Model $to, int $depth): void
    {
        $exists = ContentCollection::query()->acrossTenants()
            ->where('owner_type', $ownerType)
            ->where('owner_id', $to->getKey())
            ->where('owner_field', $collection->owner_field)
            ->exists();

        if ($exists) {
            return;
        }

        $tenantId = (int) ($to->getAttribute('tenant_id') ?? $collection->tenant_id);

        TenantContext::run($tenantId, function () use ($collection, $ownerType, $to, $tenantId, $depth): void {
            $copy = $collection->replicate(['id']);
            $copy->tenant_id = $tenantId;
            $copy->owner_type = $ownerType;
            $copy->owner_id = $to->getKey();
            $copy->save();

            foreach ($collection->rows()->acrossTenants()->get() as $row) {
                $rowCopy = $row->replicate(['id']);
                $rowCopy->tenant_id = $tenantId;
                $rowCopy->content_collection_id = $copy->getKey();
                $rowCopy->save();

                $this->copyOwned($row, $rowCopy, $depth + 1);
            }
        });
    }

    /**
     * Normalize row field definitions to the resolved definition shape: names
     * carry the "detailData." prefix, with label/type/colspan defaults.
     *
     * @param  array<int, array<string, mixed>>  $rowFields
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRowFields(array $rowFields): array
    {
        return array_values(array_map(fn(array $field): array => array_merge($field, [
            'name' => 'detailData.' . self::fieldName((string) ($field['name'] ?? '')),
            'label' => (string) ($field['label'] ?? ''),
            'type' => (string) ($field['type'] ?? 'text'),
            'colspan' => (int) ($field['colspan'] ?? 12),
        ]), array_filter($rowFields, 'is_array')));
    }
}
