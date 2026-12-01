<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Noerd\Content\Contracts\OwnsContentCollections;

/**
 * The models that own Content Collections, under a stable key that is stored
 * in `content_collections.owner_type` — never the class name, so a class may
 * move without a data migration. A container singleton; a module registers its
 * owners in its provider's boot():
 *
 *     app(ContentCollectionOwners::class)->register('cms.page', Page::class);
 *
 * noerd/content registers `content_element` and `content_collection_row`.
 */
final class ContentCollectionOwners
{
    /** @var array<string, class-string<Model&OwnsContentCollections>> */
    private array $owners = [];

    /**
     * @param  class-string<Model&OwnsContentCollections>  $modelClass
     */
    public function register(string $key, string $modelClass): void
    {
        if (! is_subclass_of($modelClass, OwnsContentCollections::class)) {
            throw new InvalidArgumentException("{$modelClass} must implement " . OwnsContentCollections::class);
        }

        $this->owners[$key] = $modelClass;
    }

    /**
     * @return class-string<Model&OwnsContentCollections>|null
     */
    public function classFor(string $key): ?string
    {
        return $this->owners[$key] ?? null;
    }

    /**
     * The key of an owner model (the most specific registered class wins).
     */
    public function keyFor(Model $owner): ?string
    {
        $match = null;

        foreach ($this->owners as $key => $class) {
            if ($owner::class === $class) {
                return $key;
            }

            if ($owner instanceof $class) {
                $match ??= $key;
            }
        }

        return $match;
    }

    /**
     * The key of a registered model class.
     *
     * @param  class-string<Model>  $modelClass
     */
    public function keyForClass(string $modelClass): ?string
    {
        foreach ($this->owners as $key => $class) {
            if ($modelClass === $class || is_subclass_of($modelClass, $class)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The owner record, or null when the key is unknown or the record gone.
     * The owner model's own scopes apply (a tenant-scoped owner of another
     * tenant is not found).
     */
    public function find(string $key, int $id): (Model&OwnsContentCollections)|null
    {
        $class = $this->classFor($key);

        if ($class === null) {
            return null;
        }

        $owner = $class::query()->find($id);

        return $owner instanceof OwnsContentCollections ? $owner : null;
    }

    /**
     * @return array<string, class-string<Model&OwnsContentCollections>>
     */
    public function all(): array
    {
        return $this->owners;
    }
}
