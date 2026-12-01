<?php

declare(strict_types=1);

namespace Noerd\Content\Contracts;

/**
 * One list of languages a tenant writes contents in — the codes a
 * ContentLanguageSource answers. noerd/content ships the content languages
 * (ContentLanguageList); a website module provides the website languages
 * (noerd/cms: its CmsLanguageList for ContentLanguageSource::Cms).
 */
interface LanguageList
{
    /**
     * Active codes of the CURRENT tenant, the default first.
     *
     * @return list<string>
     */
    public function active(): array;

    /**
     * Active codes of the given tenant (headless callers), the default first.
     *
     * @return list<string>
     */
    public function activeFor(int $tenantId): array;

    /**
     * The default code of the given tenant.
     */
    public function defaultFor(int $tenantId): string;

    /**
     * Display names of the current tenant's active codes, keyed by code, the
     * default first.
     *
     * @return array<string, string>
     */
    public function names(): array;
}
