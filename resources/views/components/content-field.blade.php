<?php

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Noerd\Content\Models\Content;
use Noerd\Content\Support\ContentFields;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Traits\EditsContentDocument;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\TenantHelper;

/*
 | The field type `content`: one text of a record (a legal text of a shop,
 | the body of a message) in the document editor, written into a content of
 | its own — `{x}_content_id` names it, the content names the record and field
 | (ContentFields). The editor is draft state: the hosting detail saves the
 | record, answers `detailStored-{host}` and this component writes the
 | document then. Owner class, content type and column are locked and checked
 | against the registry: the type must be registered for the owner's model.
 */
new class extends Component {
    use EditsContentDocument;

    #[Locked]
    public string $ownerClass = '';

    #[Locked]
    public ?int $ownerId = null;

    #[Locked]
    public string $column = '';

    #[Locked]
    public string $contentType = '';

    #[Locked]
    public string $label = '';

    #[Locked]
    public string $host = '';

    /** The document editor expects a form state; this field has none of its own. */
    #[Locked]
    public array $detailData = [];

    public function getListeners(): array
    {
        return $this->host === '' ? [] : ['detailStored-' . $this->host => 'persist'];
    }

    public function mount(string $ownerClass = '', mixed $ownerId = null, string $column = '', string $contentType = '', string $label = '', string $host = ''): void
    {
        $this->ownerClass = $ownerClass;
        $this->ownerId = is_numeric($ownerId) ? (int) $ownerId : null;
        $this->column = $column;
        $this->contentType = $contentType;
        $this->label = $label;
        $this->host = $host;

        abort_unless($this->typeFitsOwner() && AccessHelper::canReadObject($this->ownerClass), 403);
    }

    /**
     * The hosting detail stored its record: write the document into the
     * record's content of this field.
     */
    public function persist(mixed $modelId = null): void
    {
        if (! is_numeric($modelId) || ! $this->canSaveObject()) {
            return;
        }

        $record = $this->ownerRecord((int) $modelId);

        if ($record === null) {
            return;
        }

        $this->ownerId = (int) $record->getKey();
        $this->applyContentDocumentDraft();

        $content = ContentFields::ensure($record, $this->column, $this->contentType);
        $this->contentDocument = $this->contentDocumentService()->persist($content, $this->contentDocument);
    }

    public function editableContent(): ?Content
    {
        $record = $this->ownerId === null ? null : $this->ownerRecord($this->ownerId);

        return $record === null ? null : ContentFields::for($record, $this->column);
    }

    public function contentDocumentType(): string
    {
        return $this->contentType;
    }

    public function canSaveObject(): bool
    {
        return $this->typeFitsOwner() && ($this->ownerId === null
            ? AccessHelper::canCreateObject($this->ownerClass)
            : AccessHelper::canWriteObject($this->ownerClass));
    }

    /**
     * The owner record of the current tenant — named explicitly, a model
     * without the tenant scope (a settings row keyed by its tenant) included.
     */
    private function ownerRecord(int $id): ?Model
    {
        $tenantId = TenantHelper::currentTenantId();
        $record = $this->typeFitsOwner() && $tenantId !== null ? $this->ownerClass::query()->find($id) : null;

        return $record !== null && (int) $record->getAttribute('tenant_id') === (int) $tenantId ? $record : null;
    }

    /**
     * The content type is registered for the owner's model — the only pairing
     * this field writes.
     */
    private function typeFitsOwner(): bool
    {
        $type = app(ContentTypeRegistry::class)->forType($this->contentType);

        return $type !== null && $this->ownerClass !== '' && class_exists($this->ownerClass)
            && ($this->ownerClass === $type->modelClass || is_subclass_of($this->ownerClass, $type->modelClass))
            && preg_match('/^[a-z0-9_]+$/', $this->column) === 1;
    }
}; ?>

<div>
    @assets
        <x-content::editor-assets />
    @endassets

    <x-noerd::input-label :value="__($label)" />
    <x-content::content-document :config="$this->contentDocumentConfig()" />
</div>
