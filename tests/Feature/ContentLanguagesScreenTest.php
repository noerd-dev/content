<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Noerd\Content\Support\ContentLanguageCodes;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Enums\Profile;
use Noerd\Models\SetupLanguage;

uses(Noerd\Content\Tests\TestCase::class, RefreshDatabase::class);

it('lets an admin add a content language and switch the editing language to it', function (): void {
    $user = actingAsNoerdUserForApp('ZZCONTENT', profile: Profile::Admin);

    $this->get(route('content.languages'))->assertOk();

    Livewire::test('content::content-language-detail')
        ->set('detailData.code', 'uk')
        ->set('detailData.name', 'Українська')
        ->call('store')
        ->assertHasNoErrors();

    expect(ContentLanguageCodes::activeFor((int) $user->selected_tenant_id))->toContain('uk');

    Livewire::test('content::content-language-switcher')->call('setLanguage', 'uk')->assertDispatched('languageChanged');
    Livewire::test('content::content-language-switcher')->call('setLanguage', 'xx')->assertNotDispatched('languageChanged');

    expect(ContentLanguageSource::Content->selectedCode())->toBe('uk')
        ->and(session(SetupLanguage::SESSION_KEY))->toBe('uk');
});

it('keeps the content languages admin-only', function (): void {
    actingAsNoerdUserForApp('ZZCONTENT');

    $this->get(route('content.languages'))->assertForbidden();
});

it('answers every source with the content languages while no website provides its own', function (): void {
    $user = actingAsNoerdUserForApp('ZZCONTENT');

    expect(ContentLanguageSource::Cms->codes())->toBe(ContentLanguageSource::Content->codes())
        ->and(ContentLanguageSource::Cms->defaultFor((int) $user->selected_tenant_id))->toBe('en');
});

it('serves only the files of the editor bundle', function (): void {
    $script = Noerd\Content\Support\AssetManifest::scriptFile();

    $this->get(route('content.asset', ['file' => $script]))->assertOk();
    $this->get(route('content.asset', ['file' => 'composer.json']))->assertNotFound();
});
