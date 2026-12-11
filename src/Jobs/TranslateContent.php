<?php

declare(strict_types=1);

namespace Noerd\Content\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Noerd\Content\Exceptions\TranslationUnavailableException;
use Noerd\Content\Models\Content;
use Noerd\Content\Services\ContentTranslations;
use Noerd\Support\TenantContext;

/**
 * Brings the translations of one content up to date. Saving a document fires a
 * save per element — one queued job per content is enough, it reads the state
 * it finds and only has changed texts translated.
 */
class TranslateContent implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** A moment for the other rows of the same save. */
    public const int DELAY_SECONDS = 5;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $contentId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->contentId;
    }

    public function handle(ContentTranslations $translations): void
    {
        $content = Content::query()->acrossTenants()->find($this->contentId);

        if ($content === null) {
            return;
        }

        try {
            TenantContext::run((int) $content->tenant_id, fn() => $translations->sync($content));
        } catch (TranslationUnavailableException $exception) {
            // Failed at once, trying again now is pointless: the original is
            // shown, and `content:translate` comes back to it.
            Log::warning('Content not translated', ['content_id' => $this->contentId, 'reason' => ($exception->getPrevious() ?? $exception)->getMessage()]);
            $this->fail($exception);
        }
    }
}
