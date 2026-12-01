<?php

declare(strict_types=1);

namespace Noerd\Content\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Noerd\Commands\Concerns\InstallsNoerdModule;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Models\Tenant;
use Noerd\Support\TenantContext;

/**
 * Installs noerd/content: publishes the setup YAML of the content languages,
 * offers the migrations, adds "Content Languages" to the setup navigation and
 * gives every tenant its starting content languages. A support package — it
 * registers NO tenant app.
 */
class ContentInstallCommand extends Command
{
    use InstallsNoerdModule;

    protected $signature = 'noerd:install-content';

    protected $description = 'Install the noerd content module';

    protected function getModuleName(): string
    {
        return 'Content';
    }

    /**
     * @return list<string>
     */
    protected function getConfigFiles(): array
    {
        return ['content.php'];
    }

    protected function ensureModuleSetup(): void
    {
        // The table may not be migrated yet (the migrations were declined).
        if (Schema::hasTable('content_languages')) {
            foreach (Tenant::query()->pluck('id') as $tenantId) {
                TenantContext::run((int) $tenantId, fn() => ContentLanguage::ensureDefaultLanguagesForTenant((int) $tenantId));
            }
        }

        $this->ensureSetupNavigation('Administration', [
            'title' => 'Content Languages',
            'route' => 'content.languages',
            'heroicon' => 'language',
        ]);
    }
}
