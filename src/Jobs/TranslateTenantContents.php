<?php

declare(strict_types=1);

namespace Noerd\Content\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Services\ContentTranslations;

/**
 * Queues every content of a tenant that is missing a translation — after a
 * language was switched to automatic translation.
 */
class TranslateTenantContents implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $tenantId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(ContentTranslations $translations): void
    {
        if (app()->bound(ContentTranslator::class)) {
            $translations->queueOutdated($this->tenantId);
        }
    }
}
