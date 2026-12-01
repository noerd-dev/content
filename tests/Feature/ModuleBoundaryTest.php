<?php

declare(strict_types=1);

uses(Noerd\Content\Tests\TestCase::class);

/*
 | noerd/content knows neither the CMS nor the website: the namespaces are
 | forbidden in composer.json (`extra.noerd.boundary.forbidden`), and its code
 | names no `cms_` table (only the migration that leaves the CMS's
 | `cms_page_elements` to the CMS knows it).
 */
it('keeps its module boundary', function (): void {
    assertModuleBoundary(dirname(__DIR__, 2));
});

it('names no table of the CMS', function (): void {
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach (['src', 'resources/views', 'routes'] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), '.php') && preg_match("/['\"]cms_[a-z_]+['\"]/", (string) file_get_contents($file->getPathname()))) {
                $hits[] = str_replace($root . '/', '', $file->getPathname());
            }
        }
    }

    expect($hits)->toBe([]);
});
