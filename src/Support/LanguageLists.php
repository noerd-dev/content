<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Noerd\Content\Contracts\LanguageList;

/**
 * Which LanguageList answers a ContentLanguageSource. A container singleton:
 * noerd/content answers every source with the content languages until a
 * module provides another list in its provider's boot():
 *
 *     app(LanguageLists::class)->provide(ContentLanguageSource::Cms, new CmsLanguageList());
 */
final class LanguageLists
{
    /** @var array<string, LanguageList> */
    private array $lists = [];

    public function provide(ContentLanguageSource $source, LanguageList $list): void
    {
        $this->lists[$source->value] = $list;
    }

    /**
     * The list of the source — the content languages for a source nobody
     * provided (a website type without the website module).
     */
    public function for(ContentLanguageSource $source): LanguageList
    {
        return $this->lists[$source->value] ?? ($this->lists[ContentLanguageSource::Content->value] ??= new ContentLanguageList());
    }
}
