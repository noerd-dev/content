<?php

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Content\Traits\HandlesImageFields;
use Noerd\Support\LayoutFields;
use Noerd\Traits\NoerdDetail;

/*
 | The editor of one entry of a Content Collection. It has no route — the
 | modal stack mounts it with what the browser names — so the collection is
 | resolved from the locked id within the tenant scope, its OWNER decides in
 | mount() and in every action who may read and write, the form comes from the
 | collection's stored row schema and only a row OF THIS collection is ever
 | loaded, stored, copied or deleted.
 */
new class extends Component {
    use HandlesImageFields;
    use NoerdDetail;
    use WithFileUploads;

    public $detailModel = ContentCollectionRow::class;

    /**
     * A URL alias of its own: the editor opens on top of another detail that
     * binds its own id to the URL.
     */
    public ?string $detailPrimary = 'contentCollectionRowId';

    #[Locked]
    public ?int $contentCollectionId = null;

    /** The row schema the form renders — the collection's stored schema. */
    #[Locked]
    public ?array $collectionLayout = null;

    private ?ContentCollection $resolvedCollection = null;

    private bool $collectionResolved = false;

    public function mount(mixed $contentCollectionId = null): void
    {
        $this->initDetail();

        $this->contentCollectionId = is_numeric($contentCollectionId) ? (int) $contentCollectionId : $this->contentCollectionId;
        $collection = $this->collection();

        abort_unless($collection?->owner()?->mayReadContentCollections() === true, 403);

        $row = $this->modelId ? $this->row() : null;

        // A row that is not one of the collection's rows opens nothing.
        if ($this->modelId && ! $row) {
            $this->modelId = null;
        }

        $this->collectionLayout = $this->rowSchema();
        $this->detailData = $this->initializeDetailData(is_array($row?->data) ? $row->data : []);
        $this->detailData['sort'] = $row->sort ?? 0;
        $this->detailData['is_active'] = $row?->is_active ?? true;
    }

    public function hydrate(): void
    {
        $this->collectionLayout = $this->rowSchema();
    }

    /**
     * The owner key of this form's record — for the `elementCollection`
     * fields of the row schema (a collection inside an entry).
     */
    public function contentCollectionOwnerType(): string
    {
        return 'content_collection_row';
    }

    #[On('languageChanged')]
    public function onLanguageChanged(): void
    {
        // The roundtrip re-renders the translatable inputs against the new language.
    }

    public function store(): void
    {
        $collection = $this->collection();

        if (! $this->mayEdit()) {
            return;
        }

        $rules = [];
        $this->extractRulesFromFields($this->rowSchema()['fields'] ?? [], $rules);
        if ($rules !== []) {
            $this->validate($rules);
        }

        $row = app(ContentCollectionService::class)->persistRow($collection, $this->detailData, $this->modelId ? (int) $this->modelId : null);

        if (! $row instanceof ContentCollectionRow) {
            return;
        }

        $this->finishStore($row);
        $this->dispatch('refreshList-content-collection-rows-list');
        $this->dispatch('refreshList-content-collection-field');
    }

    public function copy(): void
    {
        $row = $this->row();

        if (! $this->mayEdit() || ! $row) {
            return;
        }

        $copy = app(ContentCollectionService::class)->duplicateRow($row);

        $this->modelId = $copy->id;
        $this->detailData['sort'] = $copy->sort;

        $this->dispatch('refreshList-content-collection-rows-list');
        $this->dispatch('refreshList-content-collection-field');
        $this->showSuccessIndicator = true;
    }

    public function delete(): void
    {
        if (! $this->mayEdit()) {
            return;
        }

        $this->row()?->delete();

        $this->dispatch('refreshList-content-collection-field');
        $this->closeModalProcess('content::content-collection-rows-list');
    }

    /**
     * Saving follows the owner: whoever may write the record writes its entries.
     */
    public function canSaveObject(): bool
    {
        return $this->mayEdit();
    }

    public function canDeleteObject(): bool
    {
        return $this->mayEdit();
    }

    /**
     * The language source of the entries (the owner's), for the switcher.
     */
    public function languageSourceCode(): string
    {
        return $this->languageSource()->value;
    }

    /**
     * The inputs this form renders outside its layout: sort, active and the
     * fields of the stored row schema.
     *
     * @return list<string>
     */
    protected function additionalDetailFields(): array
    {
        $fields = ['detailData.sort', 'detailData.is_active'];

        LayoutFields::walk($this->rowSchema()['fields'] ?? [], function (array $field) use (&$fields): void {
            if (is_string($field['name'] ?? null)) {
                $fields[] = $field['name'];
            }
        });

        return $fields;
    }

    /**
     * @return list<string>
     */
    protected function imageFieldNames(): array
    {
        return $this->imageFieldNamesOf($this->rowSchema()['fields'] ?? []);
    }

    private function mayEdit(): bool
    {
        return $this->collection()?->owner()?->mayEditContentCollections() === true;
    }

    /**
     * The collection the locked id names — of the current tenant (the tenant
     * scope). Resolved once per request.
     */
    private function collection(): ?ContentCollection
    {
        if (! $this->collectionResolved) {
            $this->collectionResolved = true;
            $this->resolvedCollection = $this->contentCollectionId === null ? null : ContentCollection::query()->find($this->contentCollectionId);
        }

        return $this->resolvedCollection;
    }

    private function row(): ?ContentCollectionRow
    {
        $collection = $this->collection();

        return $collection && $this->modelId ? $collection->rows()->whereKey($this->modelId)->first() : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rowSchema(): ?array
    {
        $collection = $this->collection();

        return $collection ? app(ContentCollectionService::class)->schemaFor($collection) : null;
    }

    private function languageSource(): ContentLanguageSource
    {
        return $this->collection()?->owner()?->contentCollectionLanguageSource() ?? ContentLanguageSource::Content;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function initializeDetailData(array $data): array
    {
        $languages = $this->languageSource()->writingCodes();

        foreach ($this->rowSchema()['fields'] ?? [] as $field) {
            $key = ContentCollectionService::fieldName((string) ($field['name'] ?? ''));

            if ($key === '' || ($field['type'] ?? null) === ContentCollectionService::FIELD_TYPE) {
                continue;
            }

            if (str_starts_with((string) ($field['type'] ?? ''), 'translatable')) {
                $existing = is_array($data[$key] ?? null) ? $data[$key] : [];
                foreach ($languages as $language) {
                    $existing[$language] = is_string($existing[$language] ?? null) ? $existing[$language] : '';
                }
                $data[$key] = $existing;
            } else {
                $data[$key] ??= '';
            }
        }

        return $data;
    }
}; ?>

<x-noerd::page>
    <x-slot:header>
        <x-noerd::modal-title class="flex items-center">
            {{ $collectionLayout['title'] ?? __('Entry') }}

            <div class="ml-auto">
                <livewire:content::content-language-switcher :source="$this->languageSourceCode()" />
            </div>
        </x-noerd::modal-title>
    </x-slot:header>

    <x-noerd::tab-content :layout="[]" :modelId="$modelId" :showBlock="false">
        <x-slot:tab1>
            <div class="py-4">
                <div class="mb-6 flex items-center justify-end gap-4">
                    <x-noerd::toggle wire:model="detailData.is_active" :label="__('Active')" />
                    <label for="sort" class="text-sm font-medium text-gray-600">{{ __('Sort') }}:</label>
                    <input
                        wire:model="detailData.sort"
                        id="sort"
                        type="number"
                        min="0"
                        step="1"
                        class="w-16 rounded-md border border-zinc-300 px-3 py-2 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-accent"
                    />
                </div>

                @include('noerd::components.detail.block', array_merge($collectionLayout ?? ['fields' => []], ['model' => $detailData, 'modelId' => $modelId]))
            </div>
        </x-slot:tab1>
    </x-noerd::tab-content>

    <x-slot:footer>
        @if($modelId && $this->canSaveObject())
            <x-noerd::button variant="secondary" wire:click="copy" wire:confirm="{{ __('Copy this entry?') }}">
                {{ __('Copy') }}
            </x-noerd::button>
        @endif
        <x-noerd::delete-save-bar :showDelete="isset($modelId)"/>
    </x-slot:footer>
</x-noerd::page>
