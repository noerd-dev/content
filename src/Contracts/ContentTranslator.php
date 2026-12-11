<?php

declare(strict_types=1);

namespace Noerd\Content\Contracts;

use Noerd\Content\Exceptions\TranslationUnavailableException;
use Noerd\Content\Models\Content;
use Noerd\Content\Support\TranslatableText;

/**
 * Translates the texts of a content into the languages nobody writes in.
 * noerd/content ships none: a module binds its own in its provider. Without
 * one every content language is a written one, and nothing is offered.
 */
interface ContentTranslator
{
    /**
     * Which of the tenant's translated languages this content is needed in —
     * all of them, or fewer for a content only some people read.
     *
     * @param  list<string>  $languages
     * @return list<string>
     */
    public function languagesFor(Content $content, array $languages): array;

    /**
     * The texts in the language `$to`, under the keys they came with. A text
     * that could not be translated properly is left out: its readers get the
     * original.
     *
     * @param  array<string, TranslatableText>  $texts
     * @return array<string, string>
     *
     * @throws TranslationUnavailableException when trying again soon is pointless
     */
    public function translate(Content $content, string $from, string $to, array $texts): array;
}
