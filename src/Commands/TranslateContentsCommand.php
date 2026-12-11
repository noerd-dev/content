<?php

declare(strict_types=1);

namespace Noerd\Content\Commands;

use Illuminate\Console\Command;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Services\ContentTranslations;

/**
 * Queues the contents whose translations are missing or outdated: after a
 * language was added, and hourly for whatever a failed job left behind.
 */
class TranslateContentsCommand extends Command
{
    protected $signature = 'content:translate
                            {--tenant= : Only this tenant}
                            {--language= : Only this language}
                            {--fresh : Translate everything again, corrections by hand included}';

    protected $description = 'Queue the contents that are not translated into every translated content language';

    public function handle(ContentTranslations $translations): int
    {
        if (! app()->bound(ContentTranslator::class)) {
            $this->warn('No installed module translates contents.');

            return self::SUCCESS;
        }

        $count = $translations->queueOutdated(
            $this->option('tenant') === null ? null : (int) $this->option('tenant'),
            $this->option('language'),
            (bool) $this->option('fresh'),
        );

        $this->info("Queued {$count} content(s).");

        return self::SUCCESS;
    }
}
