<?php

declare(strict_types=1);

namespace Noerd\Content\Services;

use Noerd\Content\Support\LanguageMap;
use Noerd\Content\Traits\RendersContentElements;

/**
 * Renders the elements of a content for any frontend (an employee portal, a
 * shop's legal page): `processPageElements($content, $language)` and
 * `getComponentMapping()`. The website (noerd/cms) extends it with its
 * collection entries.
 */
class ContentRenderer
{
    use RendersContentElements;

    /**
     * An empty text is no translation: the editor stores one for every language
     * somebody looked at. The reader then gets the default language instead of
     * a blank page — the same rule as ContentText.
     */
    protected function isTranslated(mixed $value): bool
    {
        return is_string($value) ? LanguageMap::hasText($value) : $value !== null && $value !== [];
    }
}
