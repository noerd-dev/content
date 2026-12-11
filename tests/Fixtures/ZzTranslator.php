<?php

declare(strict_types=1);

namespace Noerd\Content\Tests\Fixtures;

use Closure;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Models\Content;
use Noerd\Content\Support\TranslatableText;

/**
 * A translator that writes `[ro] original` and remembers what it was asked.
 */
class ZzTranslator implements ContentTranslator
{
    /** @var list<array{to: string, sources: list<string>}> */
    public array $calls = [];

    /** @var (Closure(string, array<string, TranslatableText>): array<string, string>)|null */
    public ?Closure $answer = null;

    /** @var list<string>|null the languages a content is needed in; null = all */
    public ?array $needed = null;

    public function languagesFor(Content $content, array $languages): array
    {
        return $this->needed ?? $languages;
    }

    public function translate(Content $content, string $from, string $to, array $texts): array
    {
        $this->calls[] = ['to' => $to, 'sources' => array_values(array_map(fn(TranslatableText $text): string => $text->source, $texts))];

        return $this->answer !== null
            ? ($this->answer)($to, $texts)
            : array_map(fn(TranslatableText $text): string => $text->isRichText()
                ? (string) preg_replace('/<p>/', "<p>[{$to}] ", $text->source)
                : "[{$to}] {$text->source}", $texts);
    }
}
