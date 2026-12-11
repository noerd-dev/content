<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Closure;
use Illuminate\Support\Facades\Schema;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Helpers\TenantHelper;
use Noerd\Support\RequestState;
use Throwable;

/**
 * The CONTENT languages of a tenant (`content_languages`) — the languages a
 * message, an intranet page or a legal text is written in. They are neither
 * the languages of the admin panel (SetupLanguage) nor those of the website
 * (CmsLanguageCodes); a tenant manages them in Setup → Content Languages.
 *
 * Every lookup degrades gracefully when the table is unavailable (install or
 * migration time) or empty, so a fresh installation keeps working.
 */
final class ContentLanguageCodes
{
    /**
     * Codes assumed to exist before any content language has been configured —
     * the starting languages of a tenant (ContentLanguage::ensureDefaultLanguagesForTenant()).
     *
     * @var list<string>
     */
    public const FALLBACK = ['en', 'de'];

    /**
     * Baseline for recognising a stored translatable array, always unioned with
     * the configured codes (content written before a language was removed, or
     * imported from another installation, must still be recognised).
     *
     * @var list<string>
     */
    public const BUILT_IN = ['de', 'en', 'fr', 'es', 'it', 'nl', 'pl'];

    private const MEMO = 'content.language-codes';

    private const KNOWN = 'known';

    private const TRANSLATED = 'translated:';

    /**
     * Further sources of codes a stored language map may carry (the website's
     * languages: a website page is a content too). Registered once in a
     * provider's boot(), never per request.
     *
     * @var array<string, Closure(): array<int, string>>
     */
    private static array $recognised = [];

    /**
     * Active content languages of the CURRENT tenant, default first.
     *
     * @return list<string>
     */
    public static function active(): array
    {
        $tenantId = (int) (TenantHelper::currentTenantId() ?? 0);

        // Without a tenant the global scope would answer every tenant's codes.
        if ($tenantId === 0) {
            return self::FALLBACK;
        }

        return self::activeFor($tenantId);
    }

    /**
     * Active content languages of the given tenant, default first — for
     * headless callers (queue, push, indexing) that carry the tenant.
     *
     * @return list<string>
     */
    public static function activeFor(int $tenantId): array
    {
        $memo = &RequestState::bucket(self::MEMO);

        if (isset($memo[$tenantId])) {
            return $memo[$tenantId];
        }

        $codes = self::query(
            fn(): array => ContentLanguage::query()
                ->ofTenant($tenantId)
                ->where('is_active', true)
                ->orderBy('is_default', 'desc')
                ->orderBy('sort_order')
                ->pluck('code')
                ->all(),
        );

        return $memo[$tenantId] = $codes === [] ? self::FALLBACK : $codes;
    }

    /**
     * The active content languages nobody writes in: a translator fills them
     * from the default language (`is_translated`). While no module binds one
     * (ContentTranslator), every language is a written one.
     *
     * @return list<string>
     */
    public static function translatedFor(int $tenantId): array
    {
        if ($tenantId === 0 || ! app()->bound(ContentTranslator::class)) {
            return [];
        }

        $memo = &RequestState::bucket(self::MEMO);

        return $memo[self::TRANSLATED . $tenantId] ??= self::query(
            fn(): array => ContentLanguage::query()
                ->ofTenant($tenantId)
                ->where('is_active', true)
                ->where('is_default', false)
                ->where('is_translated', true)
                ->orderBy('sort_order')
                ->pluck('code')
                ->all(),
        );
    }

    /**
     * The default content language of the given tenant.
     */
    public static function defaultFor(int $tenantId): string
    {
        return self::activeFor($tenantId)[0] ?? self::FALLBACK[0];
    }

    /**
     * The display names of the current tenant's active content languages,
     * keyed by code, default first.
     *
     * @return array<string, string>
     */
    public static function names(): array
    {
        $tenantId = (int) (TenantHelper::currentTenantId() ?? 0);
        $codes = self::active();

        $names = $tenantId === 0 ? [] : self::pairs(
            fn(): array => ContentLanguage::query()->ofTenant($tenantId)->pluck('name', 'code')->all(),
        );

        $result = [];
        foreach ($codes as $code) {
            $result[$code] = $names[$code] ?? mb_strtoupper($code);
        }

        return $result;
    }

    /**
     * Every code a stored language map of any content may carry: the built-in
     * baseline, every configured content language and every registered source.
     *
     * @return list<string>
     */
    public static function known(): array
    {
        $memo = &RequestState::bucket(self::MEMO);

        if (isset($memo[self::KNOWN])) {
            return $memo[self::KNOWN];
        }

        $codes = [
            ...self::BUILT_IN,
            ...self::query(fn(): array => ContentLanguage::query()->acrossTenants()->distinct()->pluck('code')->all()),
        ];

        foreach (self::$recognised as $source) {
            try {
                $codes = [...$codes, ...array_map('strval', $source())];
            } catch (Throwable) {
                // A source that cannot answer (its table is not migrated yet)
                // adds nothing.
            }
        }

        return $memo[self::KNOWN] = array_values(array_unique(array_filter($codes, fn(string $code): bool => $code !== '')));
    }

    /**
     * Whether an array reads as a language map: every key is a known code.
     *
     * @param  array<array-key, mixed>  $value
     */
    public static function isLanguageMap(array $value): bool
    {
        $keys = array_keys($value);

        return $keys !== [] && count(array_intersect($keys, self::known())) === count($keys);
    }

    /**
     * Add a source of codes stored language maps may carry, under a key of
     * its own (registering the same key again replaces it).
     *
     * @param  Closure(): array<int, string>  $codes
     */
    public static function recognise(string $key, Closure $codes): void
    {
        self::$recognised[$key] = $codes;
        self::clearCache();
    }

    /**
     * Drop the memoized codes — after adding, changing or removing a language.
     */
    public static function clearCache(): void
    {
        RequestState::forget(self::MEMO);
    }

    /**
     * @param  callable(): array<int, mixed>  $resolver
     * @return list<string>
     */
    private static function query(callable $resolver): array
    {
        try {
            if (! Schema::hasTable('content_languages')) {
                return [];
            }

            return array_values(array_filter(array_map(
                static fn($code): string => (string) $code,
                $resolver(),
            )));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  callable(): array<string, mixed>  $resolver
     * @return array<string, string>
     */
    private static function pairs(callable $resolver): array
    {
        try {
            if (! Schema::hasTable('content_languages')) {
                return [];
            }

            return array_map('strval', $resolver());
        } catch (Throwable) {
            return [];
        }
    }
}
