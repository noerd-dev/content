<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Noerd\Content\Contracts\LanguageList;
use Noerd\Models\SetupLanguage;

/**
 * Which languages the document of a content type is written in — declared per
 * type when it is registered (ContentTypeRegistry::register(languageSource:)).
 *
 * noerd keeps three language lists per tenant, which may, but need not, match:
 *
 * - the languages of the admin panel (SetupLanguage): what a user picks for
 *   the backend — never a source of content
 * - `Content`, the default: the tenant's content languages
 *   (`content_languages`, ContentLanguageCodes) — a message to employees,
 *   an intranet page, a legal text
 * - `Cms`: the website languages — website pages and everything the website
 *   renders. noerd/content knows no website: the module that runs one
 *   provides the list (noerd/cms: `cms_languages`) through LanguageLists;
 *   without it the source answers the content languages
 *
 * The document editor offers, accepts and stores only the codes of its type's
 * source; the language it opens in is the editing language of the session
 * when it is one of them, else the first (the default) code.
 */
enum ContentLanguageSource: string
{
    case Content = 'content';
    case Cms = 'cms';

    /**
     * The active codes of the current tenant, the default language first.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return $this->list()->active();
    }

    /**
     * The active codes of a tenant for headless callers, the default first.
     *
     * @return list<string>
     */
    public function codesFor(int $tenantId): array
    {
        return $this->list()->activeFor($tenantId);
    }

    /**
     * The language the editor works in: the session's editing language when
     * the source offers it, otherwise the default language. The session key
     * is the editing language of every backend form (translatable inputs bind
     * to it), so a form and its document always show the same language.
     */
    public function selectedCode(): string
    {
        $codes = $this->codes();
        $selected = session(SetupLanguage::SESSION_KEY);

        return is_string($selected) && in_array($selected, $codes, true) ? $selected : ($codes[0] ?? 'en');
    }

    /**
     * The default language of a tenant for headless callers.
     */
    public function defaultFor(int $tenantId): string
    {
        return $this->list()->defaultFor($tenantId);
    }

    /**
     * The best language of a tenant for a reader: the wanted one when the
     * source offers it, else the default.
     */
    public function resolveFor(int $tenantId, ?string $wanted): string
    {
        $codes = $this->codesFor($tenantId);

        return is_string($wanted) && in_array($wanted, $codes, true) ? $wanted : ($codes[0] ?? $this->defaultFor($tenantId));
    }

    /**
     * The LanguageList that answers this source.
     */
    public function list(): LanguageList
    {
        return app(LanguageLists::class)->for($this);
    }
}
