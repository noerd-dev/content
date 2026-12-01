<?php

declare(strict_types=1);

namespace Noerd\Content\Services;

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
}
