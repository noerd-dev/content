<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Noerd\Content\Contracts\OwnsContentCollections;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentCollectionOwners;
use Noerd\Facades\Noerd;

/*
 | The `elementCollection` field of a form (a website collection entry, a row
 | of another collection): the number of its entries and the button that opens
 | them. It has no route — the modal stack mounts it with what the browser
 | names — so the owner is resolved on the server from the locked owner key
 | and id, and the owner decides who may read and write its entries. The row
 | schema of a NEW collection comes from the owner's definition.
 */
new class extends Component {
    #[Locked]
    public string $ownerType = '';

    #[Locked]
    public ?int $ownerId = null;

    #[Locked]
    public string $fieldName = '';

    #[Locked]
    public string $label = '';

    public function mount(string $ownerType = '', mixed $ownerId = null, string $fieldName = '', string $label = ''): void
    {
        $this->ownerType = $ownerType;
        $this->ownerId = is_numeric($ownerId) ? (int) $ownerId : null;
        $this->fieldName = ContentCollectionService::fieldName($fieldName);
        $this->label = $label;

        // A saved owner that is not one of the current tenant, or whose
        // entries the person may not read, shows nothing.
        abort_if($this->ownerId !== null && $this->owner()?->mayReadContentCollections() !== true, 403);
    }

    /**
     * Create the collection on demand, then open its entries.
     */
    public function manage(): void
    {
        $owner = $this->owner();

        if ($owner === null || ! $owner->mayEditContentCollections()) {
            return;
        }

        $collection = app(ContentCollectionService::class)->ensure($owner, $this->fieldName);

        if ($collection !== null) {
            Noerd::modal('content::content-collection-rows-list', ['contentCollectionId' => $collection->getKey()]);
        }
    }

    #[On('refreshList-content-collection-field')]
    public function refreshCount(): void
    {
        // No-op: the roundtrip re-renders the component and recomputes the count.
    }

    #[Computed]
    public function collection(): ?ContentCollection
    {
        $owner = $this->owner();

        return $owner === null ? null : app(ContentCollectionService::class)->find($owner, $this->fieldName);
    }

    #[Computed]
    public function entryCount(): int
    {
        return (int) ($this->collection?->rows()->count() ?? 0);
    }

    private function owner(): ?OwnsContentCollections
    {
        if ($this->ownerId === null || $this->ownerType === '') {
            return null;
        }

        return app(ContentCollectionOwners::class)->find($this->ownerType, $this->ownerId);
    }
}; ?>

<div>
    <x-noerd::input-label :value="__($label)"/>

    @if($ownerId)
        <x-noerd::button
            type="button"
            wire:click="manage"
            class="!mt-0 inline-flex items-center gap-2"
        >
            <x-noerd::icons.list-bullet class="w-5 h-5"/>
            <span>{{ $this->entryCount }} {{ trans_choice('Entry|Entries', $this->entryCount) }} — {{ __('Manage') }}</span>
        </x-noerd::button>
    @else
        <p class="text-sm text-zinc-500">{{ __('Please save the entry first to manage its entries.') }}</p>
    @endif
</div>
