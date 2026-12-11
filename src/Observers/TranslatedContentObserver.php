<?php

declare(strict_types=1);

namespace Noerd\Content\Observers;

use Illuminate\Database\Eloquent\Model;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Jobs\TranslateContent;
use Noerd\Content\Services\ContentTranslations;

/**
 * Has a content translated after it (or one of its elements or entries) was
 * saved.
 */
class TranslatedContentObserver
{
    public function __construct(private readonly ContentTranslations $translations) {}

    public function saved(Model $record): void
    {
        if (! app()->bound(ContentTranslator::class)) {
            return;
        }

        $content = $this->translations->contentOf($record);

        // Who reads a message is only known once it is complete: the job asks
        // which languages are needed, here only whether there are any.
        if ($content !== null && $this->translations->isTranslated($content)) {
            TranslateContent::dispatch((int) $content->getKey())->delay(now()->addSeconds(TranslateContent::DELAY_SECONDS))->afterCommit();
        }
    }
}
