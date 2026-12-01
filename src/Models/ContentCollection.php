<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Noerd\Content\Contracts\OwnsContentCollections;
use Noerd\Content\Database\Factories\ContentCollectionFactory;
use Noerd\Content\Support\ContentCollectionOwners;
use Noerd\Traits\BelongsToTenant;

/**
 * The repeatable entries of ONE field of ONE owner (an element, a row of
 * another collection, a website collection entry): `owner_type` is a key of
 * ContentCollectionOwners, `owner_field` the field name, `fields` the row
 * schema copied from the owner's definition when the collection was created.
 * Written through ContentCollectionService.
 */
class ContentCollection extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $guarded = [];

    protected $table = 'content_collections';

    public function rows(): HasMany
    {
        return $this->hasMany(ContentCollectionRow::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * The owner record, null when its type is not registered or it is gone.
     */
    public function owner(): (Model&OwnsContentCollections)|null
    {
        return app(ContentCollectionOwners::class)->find((string) $this->owner_type, (int) $this->owner_id);
    }

    protected static function newFactory(): ContentCollectionFactory
    {
        return ContentCollectionFactory::new();
    }

    protected static function booted(): void
    {
        // The rows would cascade away through the foreign key — past their
        // model hooks, leaving the collections they own behind.
        static::deleting(function (self $collection): void {
            ContentCollectionRow::query()
                ->acrossTenants()
                ->where('content_collection_id', $collection->getKey())
                ->get()
                ->each
                ->delete();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
        ];
    }
}
