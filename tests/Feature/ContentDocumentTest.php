<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Content\Services\ContentDocumentService;
use Noerd\Content\Services\ContentRenderer;
use Noerd\Content\Support\ContentText;
use Noerd\Content\Tests\Fixtures\ZzDocument;
use Noerd\Content\Tests\Traits\CreatesContentFixtures;
use Noerd\Models\SetupLanguage;

uses(Noerd\Content\Tests\TestCase::class, RefreshDatabase::class, CreatesContentFixtures::class);

/*
 | A content of a module that is no website: written in the tenant's content
 | languages, in any of them, whatever the admin panel runs — without the CMS.
 */
beforeEach(function (): void {
    $this->user = actingAsNoerdUserForApp('ZZCONTENT');
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->registerZzTypes();
    $this->createShiftPlanElement();
    ContentLanguage::factory()->code('pl', 'Polski')->create(['tenant_id' => $this->tenantId]);
});

afterEach(function (): void {
    $this->removeContentFixtures();
});

it('runs without the CMS', function (): void {
    expect(collect(app()->getLoadedProviders())->keys()->filter(fn(string $provider): bool => str_contains($provider, '\\Cms\\'))->all())->toBe([])
        ->and(Illuminate\Support\Facades\Schema::hasTable('cms_pages'))->toBeFalse()
        ->and(Illuminate\Support\Facades\Schema::hasTable('contents'))->toBeTrue();
});

it('gives a new tenant English and German as content languages', function (): void {
    expect(ContentLanguage::query()->ofTenant($this->tenantId)->orderBy('sort_order')->pluck('code')->all())->toBe(['en', 'de', 'pl']);
});

it('stores and reads a document in a content language the admin panel does not run', function (): void {
    ContentLanguage::query()->ofTenant($this->tenantId)->where('code', 'de')->update(['is_default' => true]);
    ContentLanguage::query()->ofTenant($this->tenantId)->where('code', 'en')->update(['is_default' => false]);
    Noerd\Content\Support\ContentLanguageCodes::clearCache();
    $document = ZzDocument::create(['tenant_id' => $this->tenantId, 'name' => ['de' => 'Schichtplan', 'pl' => 'Grafik']]);
    $service = app(ContentDocumentService::class);
    $codes = ContentDocumentService::editableLanguageCodes(ZzDocument::TYPE);

    $working = $service->apply([], [['kind' => 'text', 'uid' => 'n1', 'html' => '<h2>Witamy</h2><p>Cześć</p>']], 'pl', $service->allowedKeys(ZzDocument::TYPE), $codes);
    $working = $service->apply($working, [['kind' => 'text', 'uid' => 'n1', 'html' => '<p>Hallo</p>']], 'de', $service->allowedKeys(ZzDocument::TYPE), $codes);
    $service->persist($document->ownContent(), $working);

    $content = $document->ownContent()->fresh();

    expect(SetupLanguage::activeCodes())->not->toContain('pl')
        ->and($codes)->toBe(['de', 'en', 'pl'])
        ->and(ContentText::markdown($content, true, 'pl'))->toBe("# Grafik\n\n### Witamy\n\nCześć")
        ->and(ContentText::plainText($content, 'pl'))->toBe("Witamy\n\nCześć")
        ->and(ContentText::plainText($content, 'de'))->toBe('Hallo')
        // A language the tenant does not write in reads the default one.
        ->and(ContentText::plainText($content, 'fr'))->toBe('Hallo');
});

it('offers only the content languages to the editor', function (): void {
    expect(ContentDocumentService::editableLanguageCodes(ZzDocument::TYPE))->toBe(['en', 'de', 'pl'])
        ->not->toContain('fr');
});

it('renders the elements in the reader language for a frontend without the website', function (): void {
    $document = ZzDocument::create(['tenant_id' => $this->tenantId, 'name' => ['de' => 'Plan']]);
    ContentElement::create(['content_id' => $document->content_id, 'element_key' => 'zz_shift_plan', 'sort' => 0, 'data' => ['headline' => ['de' => 'Woche', 'pl' => 'Tydzień']]]);

    $renderer = app(ContentRenderer::class);
    $elements = $renderer->processPageElements($document->ownContent(), 'pl');

    expect($elements[0]['data']->headline)->toBe('Tydzień')
        ->and($renderer->getComponentMapping())->toHaveKey('zz_shift_plan')
        ->and($renderer->getComponentMapping()['rich_text'])->toBe('content::elements.rich-text');
});

it('offers only the elements of the type and none to a text-only type', function (): void {
    $service = app(ContentDocumentService::class);

    expect($service->allowedKeys(ZzDocument::TYPE))->toBe(['zz_shift_plan'])
        ->and($service->allowedKeys(Noerd\Content\Tests\Fixtures\ZzNotice::TYPE))->toBe([]);

    $working = $service->apply([], [
        ['kind' => 'text', 'uid' => 'n1', 'html' => '<p>Impressum</p>'],
        ['kind' => 'element', 'uid' => 'n2', 'key' => 'zz_shift_plan', 'data' => []],
    ], 'de', $service->allowedKeys(Noerd\Content\Tests\Fixtures\ZzNotice::TYPE), ['de']);

    expect(array_column($working, 'kind'))->toBe(['text']);
});

it('copies and deletes the content with its record', function (): void {
    $document = ZzDocument::create(['tenant_id' => $this->tenantId, 'name' => ['de' => 'Plan']]);
    ContentElement::create(['content_id' => $document->content_id, 'element_key' => 'zz_shift_plan', 'sort' => 0, 'data' => []]);

    $copy = $document->replicate();
    $copy->save();

    expect($copy->content_id)->not->toBe($document->content_id)
        ->and($copy->elements()->count())->toBe(1);

    $contentId = $document->content_id;
    $document->delete();

    expect(Content::query()->find($contentId))->toBeNull()
        ->and(ContentElement::query()->where('content_id', $contentId)->exists())->toBeFalse();
});
