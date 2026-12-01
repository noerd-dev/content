<?php

declare(strict_types=1);

namespace Noerd\Content\Contracts;

use Noerd\Content\Support\ContentLanguageSource;

/**
 * A record that owns Content Collections through its `elementCollection`
 * fields: a content element, a row of another collection, a website
 * collection entry (noerd/cms). The owner answers everything the collection
 * screens may not take from the browser — its tenant, the server-side field
 * definition, the languages and who may read and write its entries.
 *
 * An owner model is registered under a stable key on ContentCollectionOwners.
 */
interface OwnsContentCollections
{
    /**
     * The tenant the owner's collections belong to.
     */
    public function contentCollectionTenantId(): int;

    /**
     * A readable name of the owner (the element title, the entry name), part
     * of the collection's display name.
     */
    public function contentCollectionOwnerName(): string;

    /**
     * The `elementCollection` field definition named $field, from the owner's
     * server-side definition (element YAML, collection definition, the stored
     * row schema of the parent collection) — null when the owner has none.
     *
     * @return array<string, mixed>|null
     */
    public function contentCollectionField(string $field): ?array;

    /**
     * The languages the translatable values of the entries are written in.
     */
    public function contentCollectionLanguageSource(): ContentLanguageSource;

    /**
     * Whether the signed-in person may see the owner's entries.
     */
    public function mayReadContentCollections(): bool;

    /**
     * Whether the signed-in person may create, change and delete them.
     */
    public function mayEditContentCollections(): bool;
}
