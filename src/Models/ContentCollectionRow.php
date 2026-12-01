<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Content\Contracts\OwnsContentCollections;
use Noerd\Content\Database\Factories\ContentCollectionRowFactory;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Traits\BelongsToTenant;

/**
 * One entry of a Content Collection: `data` holds the values of the
 * collection's row schema. A row may own collections itself (a row field of
 * type `elementCollection`); everything else it answers as an owner comes
 * from its collection and that collection's owner.
 */
class ContentCollectionRow extends Model implements OwnsContentCollections
{
    use BelongsToTenant;
    use HasFactory;

    protected $guarded = [];

    protected $table = 'content_collection_rows';

    public function collection(): BelongsTo
    {
        return $this->belongsTo(ContentCollection::class, 'content_collection_id');
    }

    public function contentCollectionTenantId(): int
    {
        return (int) $this->tenant_id;
    }

    public function contentCollectionOwnerName(): string
    {
        return (string) ($this->collection?->name ?? '');
    }

    public function contentCollectionField(string $field): ?array
    {
        return ContentCollectionService::collectionFieldIn(FieldHelper::flattenFields($this->collection?->fields ?? []), $field);
    }

    public function contentCollectionLanguageSource(): ContentLanguageSource
    {
        return $this->collection?->owner()?->contentCollectionLanguageSource() ?? ContentLanguageSource::Content;
    }

    public function mayReadContentCollections(): bool
    {
        return (bool) $this->collection?->owner()?->mayReadContentCollections();
    }

    public function mayEditContentCollections(): bool
    {
        return (bool) $this->collection?->owner()?->mayEditContentCollections();
    }

    protected static function newFactory(): ContentCollectionRowFactory
    {
        return ContentCollectionRowFactory::new();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            app(ContentCollectionService::class)->deleteOwned($row);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
