<?php

declare(strict_types=1);

namespace Noerd\Content\Commands;

/**
 * Republishes the setup YAML, a missing config and the navigation entry.
 * Like every update command it runs no migrations.
 */
class ContentUpdateCommand extends ContentInstallCommand
{
    protected $signature = 'noerd:update-content';

    protected $description = 'Update the noerd content module';
}
