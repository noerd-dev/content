<?php

declare(strict_types=1);

namespace Noerd\Content\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Noerd\Content\Models\Content;
use Noerd\Content\Support\ContentTypeRegistry;

/**
 * Contents nobody owns any more: of a REGISTERED type, without the record
 * that extends them (ExtendsContent) or whose field holds them (field type
 * `content`). Contents of a type no installed module registers are never
 * touched — the module may only be switched off. A dry run by default;
 * `--force` deletes through the models, so the elements and their Content
 * Collections go too.
 */
class PruneOrphanedContentsCommand extends Command
{
    protected $signature = 'content:prune-orphans
                            {--tenant= : Only this tenant}
                            {--type=* : Only these content types}
                            {--force : Delete the orphaned contents (otherwise only report them)}';

    protected $description = 'Report (or with --force delete) contents no record owns any more';

    public function handle(ContentTypeRegistry $registry): int
    {
        $types = array_keys($registry->types());
        $only = array_filter((array) $this->option('type'));

        if ($only !== []) {
            $types = array_values(array_intersect($types, $only));
        }

        $orphans = [];

        foreach ($types as $type) {
            $query = Content::query()->acrossTenants()->where('type', $type);

            if ($this->option('tenant')) {
                $query->where('tenant_id', (int) $this->option('tenant'));
            }

            $query->orderBy('id')->chunkById(200, function ($contents) use (&$orphans): void {
                foreach ($contents as $content) {
                    if ($content->extension() === null) {
                        $orphans[] = $content;
                    }
                }
            });
        }

        if ($orphans === []) {
            $this->info('No orphaned contents found.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn(count($orphans) . ' orphaned content(s) found. Run with --force to delete them.');

            return self::SUCCESS;
        }

        foreach ($orphans as $content) {
            DB::transaction(fn() => $content->delete());
        }

        $this->info('Deleted ' . count($orphans) . ' orphaned content(s).');

        return self::SUCCESS;
    }
}
