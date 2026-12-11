<?php

declare(strict_types=1);

namespace Noerd\Content\Concerns;

use Noerd\Helpers\TenantHelper;

/**
 * The invariant of a tenant's language list (website languages, content
 * languages): the first language of a tenant is its active default, exactly
 * one language is the default, and deleting the default promotes the next
 * active language. A model using it implements languageCodesChanged() to drop
 * its memoized codes.
 */
trait KeepsOneDefaultLanguage
{
    abstract protected static function languageCodesChanged(): void;

    protected static function bootKeepsOneDefaultLanguage(): void
    {
        // Adding, changing or removing a language changes which codes count as
        // translatable — drop the memoized lists.
        static::saved(fn() => static::languageCodesChanged());
        static::deleted(fn() => static::languageCodesChanged());

        static::deleted(function (self $language): void {
            if ($language->is_default) {
                $newDefault = static::query()->ofTenant((int) $language->tenant_id)
                    ->where('is_active', true)
                    ->first();

                $newDefault?->update(['is_default' => true]);
            }
        });

        static::saving(function (self $language): void {
            // The first language of a tenant is its default. The tenant is only
            // stamped on `creating`, after this event: a language added in a
            // form names none yet.
            $tenantId = (int) ($language->tenant_id ?? TenantHelper::currentTenantId());

            if (! $language->exists && static::query()->ofTenant($tenantId)->count() === 0) {
                $language->is_default = true;
                $language->is_active = true;
            }
        });

        static::saved(function (self $language): void {
            if ($language->is_default) {
                static::query()->ofTenant((int) $language->tenant_id)
                    ->where('id', '!=', $language->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $hasDefault = static::query()->ofTenant((int) $language->tenant_id)
                ->where('is_default', true)
                ->exists();

            if (! $hasDefault) {
                static::query()->ofTenant((int) $language->tenant_id)
                    ->where('is_active', true)
                    ->first()
                    ?->update(['is_default' => true]);
            }
        });
    }
}
