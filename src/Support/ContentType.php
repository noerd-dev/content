<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * One registered kind of content: the extension model that carries its own
 * columns, the record route/component that opens it, the languages its
 * document is written in and the elements it may hold.
 */
final readonly class ContentType
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $modelClass,
        public ?string $detailRoute = null,
        public ?string $detailComponent = null,
        public ContentLanguageSource $languageSource = ContentLanguageSource::Content,
        public bool|array $elements = true,
    ) {}

    /**
     * Whether the document may hold the element: every element serving the
     * type (`true`), none — running text only, the Markdown editor of a legal
     * text (`false`) — or only the keys of an allowlist.
     */
    public function allowsElement(string $elementKey): bool
    {
        return is_array($this->elements) ? in_array($elementKey, $this->elements, true) : $this->elements;
    }
}
