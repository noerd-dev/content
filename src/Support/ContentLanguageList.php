<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Noerd\Content\Contracts\LanguageList;

/**
 * The tenant's content languages (`content_languages`) as a LanguageList.
 */
final class ContentLanguageList implements LanguageList
{
    public function active(): array
    {
        return ContentLanguageCodes::active();
    }

    public function activeFor(int $tenantId): array
    {
        return ContentLanguageCodes::activeFor($tenantId);
    }

    public function defaultFor(int $tenantId): string
    {
        return ContentLanguageCodes::defaultFor($tenantId);
    }

    public function names(): array
    {
        return ContentLanguageCodes::names();
    }
}
