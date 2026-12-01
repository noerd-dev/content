<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Content\Contracts\OwnsContentCollections;
use Noerd\Content\Database\Factories\ContentElementFactory;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Helpers\AccessHelper;

/**
 * One element of a content (text block, image, …): the element key names the
 * Blade + YAML pair, `data` holds the field values. The row carries no tenant —
 * it is reached through its content, whose tenant scope guards it.
 */
class ContentElement extends Model implements OwnsContentCollections
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'content_elements';

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function contentCollectionTenantId(): int
    {
        // Headless callers (a copy, an import) carry no tenant context: the
        // element's content names its tenant.
        return (int) Content::query()->acrossTenants()->whereKey($this->content_id)->value('tenant_id');
    }

    public function contentCollectionOwnerName(): string
    {
        return (string) (FieldHelper::getElementFields((string) $this->element_key)['title'] ?? $this->element_key);
    }

    public function contentCollectionField(string $field): ?array
    {
        $definition = FieldHelper::getElementFields((string) $this->element_key);

        return ContentCollectionService::collectionFieldIn(FieldHelper::flattenFields($definition['fields'] ?? []), $field);
    }

    public function contentCollectionLanguageSource(): ContentLanguageSource
    {
        $type = Content::query()->acrossTenants()->whereKey($this->content_id)->value('type');

        return app(ContentTypeRegistry::class)->languageSource((string) $type);
    }

    public function mayReadContentCollections(): bool
    {
        $record = $this->ownContent()?->extension();

        return $record !== null && AccessHelper::canReadObject($record::class);
    }

    public function mayEditContentCollections(): bool
    {
        $record = $this->ownContent()?->extension();

        return $record !== null && AccessHelper::canWriteObject($record::class);
    }

    protected static function newFactory(): ContentElementFactory
    {
        return ContentElementFactory::new();
    }

    protected static function booted(): void
    {
        // The collections of the element's `elementCollection` fields go with
        // it — through the models, so their rows' collections go too.
        static::deleting(function (self $element): void {
            app(ContentCollectionService::class)->deleteOwned($element);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /**
     * The element's content within the tenant scope — null for an element of
     * another tenant.
     */
    private function ownContent(): ?Content
    {
        return $this->relationLoaded('content') ? $this->content : $this->content()->first();
    }
}
