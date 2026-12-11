<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Noerd\Content\Concerns\KeepsOneDefaultLanguage;
use Noerd\Content\Database\Factories\ContentLanguageFactory;
use Noerd\Content\Jobs\TranslateTenantContents;
use Noerd\Content\Support\ContentLanguageCodes;
use Noerd\Support\TenantContext;
use Noerd\Traits\BelongsToTenant;

/**
 * A language the tenant's CONTENTS are read in (a message to employees, an
 * intranet page, a legal text) — written by people, or with `is_translated`
 * filled by a translator from the default language. It is its own list, independent of the
 * languages the backend runs in (SetupLanguage — what a user picks for the
 * admin panel) and of the website's languages (CmsLanguage): a tenant with a
 * German-only backend still reaches its people in Polish.
 */
class ContentLanguage extends Model
{
    use BelongsToTenant;
    use HasFactory;
    use KeepsOneDefaultLanguage;

    /**
     * What a language code may look like: `de`, `en`, `en-GB`, `zh-Hant`.
     */
    public const CODE_PATTERN = '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,4})?$/';

    protected $guarded = [];

    /**
     * The starting languages of a tenant that has none yet (English as the
     * default, German). A tenant with any content language keeps its list.
     */
    public static function ensureDefaultLanguagesForTenant(int $tenantId): void
    {
        if (static::query()->ofTenant($tenantId)->exists()) {
            return;
        }

        // A tenant may be created by somebody working in another one (a super admin).
        TenantContext::run($tenantId, function () use ($tenantId): void {
            foreach ([['en', 'English'], ['de', 'Deutsch']] as $position => [$code, $name]) {
                static::create([
                    'tenant_id' => $tenantId,
                    'code' => $code,
                    'name' => $name,
                    'is_active' => true,
                    'is_default' => $position === 0,
                    'sort_order' => $position,
                ]);
            }
        });
    }

    protected static function booted(): void
    {
        // The default language is what the others are translated FROM — also
        // when it became the default because the former one was deleted.
        static::saving(function (self $language): void {
            if ($language->is_default) {
                $language->is_translated = false;
            }
        });

        static::saved(function (self $language): void {
            if ($language->is_translated && $language->is_active && ($language->wasRecentlyCreated || $language->wasChanged(['is_translated', 'is_active', 'code']))) {
                TranslateTenantContents::dispatch((int) $language->tenant_id)->afterCommit();
            }
        });
    }

    protected static function newFactory(): ContentLanguageFactory
    {
        return ContentLanguageFactory::new();
    }

    protected static function languageCodesChanged(): void
    {
        ContentLanguageCodes::clearCache();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'is_translated' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
