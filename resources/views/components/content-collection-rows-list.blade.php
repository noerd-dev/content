<?php

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Facades\Noerd;
use Noerd\Helpers\FormatHelper;
use Noerd\Support\ColumnFilterParser;
use Noerd\Traits\NoerdList;

/*
 | The entries of one Content Collection. It has no route — the modal stack
 | mounts it with what the browser names — so the collection is resolved from
 | the locked id within the tenant scope, and its owner decides who may see and
 | write the entries. The columns come from the collection's stored row schema.
 */
new class extends Component {
    use NoerdList;

    public $listModel = ContentCollectionRow::class;

    #[Locked]
    public ?int $contentCollectionId = null;

    public function mount(mixed $contentCollectionId = null): void
    {
        $this->contentCollectionId = is_numeric($contentCollectionId) ? (int) $contentCollectionId : null;

        abort_unless($this->collection()?->owner()?->mayReadContentCollections() === true, 403);

        $this->mountList();
    }

    #[On('refreshList-content-collection-rows-list')]
    public function refreshRows(): void
    {
        // The roundtrip re-renders the rows.
    }

    public function listAction(mixed $modelId = null, array $relations = []): void
    {
        if ($this->collection() === null) {
            return;
        }

        Noerd::modal('content::content-collection-row-detail', [
            'modelId' => is_numeric($modelId) ? (int) $modelId : null,
            'contentCollectionId' => $this->contentCollectionId,
        ]);
    }

    public function listData(): array
    {
        $collection = $this->collection();
        $fields = $collection?->fields ?? [];
        $source = $collection?->owner()?->contentCollectionLanguageSource() ?? ContentLanguageSource::Content;
        $language = $source->selectedCode();
        $codes = $source->codes();

        $query = ContentCollectionRow::query()
            ->where('content_collection_id', $collection?->getKey() ?? 0)
            ->orderBy('sort')
            ->orderBy('id');

        if ($this->search !== '' && $this->search !== null) {
            $query->where(function ($query) use ($fields, $codes): void {
                foreach ($fields as $field) {
                    $key = ContentCollectionService::fieldName((string) ($field['name'] ?? ''));

                    if ($key === '' || in_array($field['type'] ?? '', ['image', ContentCollectionService::FIELD_TYPE], true)) {
                        continue;
                    }

                    foreach ($codes as $code) {
                        ColumnFilterParser::applyLikeContains($query, "data->{$key}->{$code}", (string) $this->search, 'or');
                    }
                    ColumnFilterParser::applyLikeContains($query, "data->{$key}", (string) $this->search, 'or');
                }
            });
        }

        $rows = $this->paginateList($query);
        $nested = app(ContentCollectionService::class)->ownedBy('content_collection_row', $rows->getCollection()->pluck('id')->all());

        $rows->getCollection()->transform(function (ContentCollectionRow $row) use ($fields, $language, $nested): array {
            $data = is_array($row->data) ? $row->data : [];
            $display = [
                'id' => $row->id,
                'sort' => $row->sort,
                'is_active' => $row->is_active ? __('Yes') : __('No'),
                'updated_at' => FormatHelper::dateTime($row->updated_at),
            ];

            foreach ($fields as $field) {
                $key = ContentCollectionService::fieldName((string) ($field['name'] ?? ''));
                $type = (string) ($field['type'] ?? '');

                if ($key === '') {
                    continue;
                }

                $value = match (true) {
                    $type === ContentCollectionService::FIELD_TYPE => (function () use ($nested, $row, $key): string {
                        $count = (int) ($nested->get($row->id, collect())->firstWhere('owner_field', $key)?->rows()->count() ?? 0);

                        return $count > 0 ? $count . ' ' . trans_choice('Entry|Entries', $count) : '';
                    })(),
                    $type === 'image' => filled($data[$key] ?? null) ? '✓ ' . __('Image present') : '',
                    default => $this->displayValue($data[$key] ?? null, $language),
                };

                $display[$key] = $value !== '' ? $value : '-';
            }

            return $display;
        });

        $columns = [];
        foreach ($fields as $field) {
            $key = ContentCollectionService::fieldName((string) ($field['name'] ?? ''));

            if ($key !== '') {
                $columns[] = ['field' => $key, 'label' => (string) ($field['label'] ?? $key), 'width' => 1];
            }
        }
        $columns[] = ['field' => 'sort', 'label' => __('Sort'), 'width' => 0.5];
        $columns[] = ['field' => 'is_active', 'label' => __('Active'), 'width' => 0.5];
        $columns[] = ['field' => 'updated_at', 'label' => __('Last Modified')];

        $mayEdit = $collection?->owner()?->mayEditContentCollections() === true;

        return $this->buildList($rows, [
            'title' => (string) ($collection?->name ?: __('Entries')),
            'actions' => $mayEdit ? [['label' => 'New Entry', 'action' => 'listAction', 'shortcut' => 'n']] : [],
            'disableSearch' => false,
            'columns' => $columns,
        ]);
    }

    private function collection(): ?ContentCollection
    {
        return $this->contentCollectionId === null ? null : ContentCollection::query()->find($this->contentCollectionId);
    }

    private function displayValue(mixed $value, string $language): string
    {
        if (is_array($value)) {
            $value = is_string($value[$language] ?? null) && $value[$language] !== ''
                ? $value[$language]
                : collect($value)->first(fn(mixed $candidate): bool => is_string($candidate) && $candidate !== '');
        }

        return is_scalar($value) ? mb_strimwidth(strip_tags((string) $value), 0, 120, '…') : '';
    }
}; ?>

<x-noerd::page>
    <x-noerd::list />
</x-noerd::page>
