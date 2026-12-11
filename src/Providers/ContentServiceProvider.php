<?php

declare(strict_types=1);

namespace Noerd\Content\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Noerd\Content\Commands\ContentInstallCommand;
use Noerd\Content\Commands\ContentUpdateCommand;
use Noerd\Content\Commands\PruneOrphanedContentsCommand;
use Noerd\Content\Commands\TranslateContentsCommand;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Http\Controllers\AssetController;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Content\Observers\TranslatedContentObserver;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Support\ContentCollectionOwners;
use Noerd\Content\Support\ContentLanguageCodes;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\LanguageLists;
use Noerd\Models\Tenant;
use Noerd\Providers\NoerdModuleServiceProvider;
use Noerd\Support\ComponentAccessGuard;
use Noerd\Support\FieldTypeDefinition;

/**
 * noerd/content: the contents of every module — the document editor, the
 * elements, Content Collections, the content languages and the field type
 * `content`. A support package: no tenant app, its only screens are the
 * content languages in the setup.
 */
class ContentServiceProvider extends NoerdModuleServiceProvider
{
    protected string $moduleKey = 'content';

    protected array $commands = [
        ContentInstallCommand::class,
        ContentUpdateCommand::class,
        PruneOrphanedContentsCommand::class,
        TranslateContentsCommand::class,
    ];

    protected array $configs = ['content'];

    protected function registerModule(): void
    {
        $this->app->singleton(ContentTypeRegistry::class);
        $this->app->singleton(LanguageLists::class);
        $this->app->singleton(ContentCollectionOwners::class);
    }

    /**
     * @return array<string, FieldTypeDefinition>
     */
    protected function fieldTypes(): array
    {
        return [
            // The entries of a Content Collection: their count and the button
            // that opens them. The owner is the record of the form: a
            // component names its owner key itself
            // (contentCollectionOwnerType()), else the key of its detail model.
            ContentCollectionService::FIELD_TYPE => FieldTypeDefinition::livewire(
                'content::content-collection-field',
                resolver: fn(array $field, mixed $component, mixed $detailData, mixed $modelId): array => [
                    'ownerType' => self::collectionOwnerTypeOf($component),
                    'ownerId' => $modelId,
                    'fieldName' => ContentCollectionService::fieldName((string) ($field['name'] ?? '')),
                    'label' => (string) ($field['label'] ?? ''),
                ],
                keyResolver: fn(array $field, mixed $component, mixed $detailData, mixed $modelId): string => 'content-collection-' . ContentCollectionService::fieldName((string) ($field['name'] ?? '')) . '-' . ($modelId ?? 'new'),
            ),
            // Several texts of one record: each `type: content` field edits a
            // content of its own ({x}_content_id column) in the document editor.
            'content' => FieldTypeDefinition::livewire(
                'content::content-field',
                resolver: fn(array $field, mixed $component, mixed $detailData, mixed $modelId): array => [
                    'ownerClass' => self::contentFieldOwnerClassOf($component),
                    // A settings page edits a tenant singleton: its row id is in the form.
                    'ownerId' => $modelId ?? (is_array($detailData) ? ($detailData['id'] ?? null) : null),
                    'column' => ContentCollectionService::fieldName((string) ($field['name'] ?? '')),
                    'contentType' => (string) ($field['contentType'] ?? ''),
                    'label' => (string) ($field['label'] ?? ''),
                    'host' => is_object($component) && method_exists($component, 'getName') ? $component->getName() : '',
                ],
                keyResolver: fn(array $field, mixed $component, mixed $detailData, mixed $modelId): string => 'content-field-' . ContentCollectionService::fieldName((string) ($field['name'] ?? '')) . '-' . ($modelId ?? 'new'),
            ),
        ];
    }

    /**
     * @return array<string, callable(): array<int|string, string>>
     */
    protected function picklists(): array
    {
        return [
            // The content languages of the current tenant, for a record that
            // names the language its reader reads in (an employee).
            'contentLanguageOptions' => fn(): array => ['' => __('Default language')] + ContentLanguageCodes::names(),
        ];
    }

    protected function bootModule(): void
    {
        Route::get('/content-assets/{file}', AssetController::class)
            ->where('file', '[A-Za-z0-9._-]+')
            ->name('content.asset');

        // Tenant-wide configuration: admins only, also through the modal stack.
        ComponentAccessGuard::registerAdminComponents([
            'content::content-languages-list',
            'content::content-language-detail',
        ]);

        $owners = $this->app->make(ContentCollectionOwners::class);
        $owners->register('content_element', ContentElement::class);
        $owners->register('content_collection_row', ContentCollectionRow::class);

        // Every tenant starts with content languages of its own (independent
        // of the admin panel's and the website's languages).
        Tenant::created(function (Tenant $tenant): void {
            ContentLanguage::ensureDefaultLanguagesForTenant((int) $tenant->id);
        });

        Content::observe(TranslatedContentObserver::class);
        ContentElement::observe(TranslatedContentObserver::class);
        ContentCollectionRow::observe(TranslatedContentObserver::class);

        // What a failed job or a used-up budget left untranslated.
        if ($this->app->runningInConsole()) {
            $this->app->booted(function (): void {
                if ($this->app->bound(ContentTranslator::class)) {
                    $this->app->make(Schedule::class)->command('content:translate')->hourly()->withoutOverlapping();
                }
            });
        }
    }

    /**
     * The model a form edits: a detail's `$detailModel`, a settings page's
     * model of its form state `detailData`.
     */
    private static function contentFieldOwnerClassOf(mixed $component): string
    {
        if (! is_object($component)) {
            return '';
        }

        if (isset($component->detailModel) && is_string($component->detailModel)) {
            return $component->detailModel;
        }

        $settings = isset($component->settingsModels) && is_array($component->settingsModels) ? $component->settingsModels : [];

        return is_string($settings['detailData'] ?? null) ? $settings['detailData'] : '';
    }

    /**
     * The owner key of the record a form edits.
     */
    private static function collectionOwnerTypeOf(mixed $component): string
    {
        if (is_object($component) && method_exists($component, 'contentCollectionOwnerType')) {
            return (string) $component->contentCollectionOwnerType();
        }

        $model = is_object($component) && isset($component->detailModel) && is_string($component->detailModel) ? $component->detailModel : null;

        return $model !== null ? (string) app(ContentCollectionOwners::class)->keyForClass($model) : '';
    }
}
