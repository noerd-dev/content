<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Exceptions\TranslationUnavailableException;
use Noerd\Content\Jobs\TranslateContent;
use Noerd\Content\Jobs\TranslateTenantContents;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Content\Models\ContentTranslation;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Services\ContentRenderer;
use Noerd\Content\Services\ContentTranslations;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Content\Support\ContentText;
use Noerd\Content\Tests\Fixtures\ZzDocument;
use Noerd\Content\Tests\Fixtures\ZzTranslator;
use Noerd\Content\Tests\Traits\CreatesContentFixtures;
use Noerd\Enums\Profile;
use Noerd\Models\SetupLanguage;

uses(Noerd\Content\Tests\TestCase::class, RefreshDatabase::class, CreatesContentFixtures::class);

beforeEach(function (): void {
    Queue::fake();

    $this->translator = new ZzTranslator();
    app()->instance(ContentTranslator::class, $this->translator);

    $this->user = actingAsNoerdUserForApp('ZZCONTENT', profile: Profile::Admin);
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->registerZzTypes();
    $this->createShiftPlanElement();

    ContentLanguage::query()->where('code', 'de')->firstOrFail()->update(['is_default' => true]);
    ContentLanguage::query()->where('code', 'en')->firstOrFail()->update(['is_translated' => true]);
    ContentLanguage::create(['tenant_id' => $this->tenantId, 'code' => 'ro', 'name' => 'Română', 'is_active' => true, 'is_translated' => true, 'sort_order' => 5]);

    $this->document = ZzDocument::create(['tenant_id' => $this->tenantId, 'name' => ['de' => 'Schichtplan']]);
    $this->text = ContentElement::create(['content_id' => $this->document->content_id, 'element_key' => 'rich_text', 'sort' => 0, 'data' => ['text' => ['de' => '<p>Hallo</p>']]]);
    $this->plan = ContentElement::create(['content_id' => $this->document->content_id, 'element_key' => 'zz_shift_plan', 'sort' => 1, 'data' => ['headline' => ['de' => 'Woche 5']]]);
    app(ContentCollectionService::class)->importItems($this->plan, 'days', [['day' => ['de' => 'Montag'], 'from' => '08:00'], ['day' => ['de' => '24.12.'], 'from' => '09:00']]);

    $this->content = $this->document->ownContent();
    $this->service = app(ContentTranslations::class);
    $this->render = fn(string $language): array => app(ContentRenderer::class)->processPageElements($this->document->ownContent(), $language);
});

afterEach(fn() => $this->removeContentFixtures());

it('translates name, running text, elements and entries, and reads them', function (): void {
    $this->service->sync($this->content);

    expect($this->translator->calls)->toHaveCount(2)
        ->and($this->translator->calls[0]['sources'])->toBe(['Schichtplan', '<p>Hallo</p>', 'Woche 5', 'Montag']);

    $elements = ($this->render)('ro');

    expect($this->content->fresh()->localizedName('ro'))->toBe('[ro] Schichtplan')
        ->and($elements[0]['data']->text)->toBe('<p>[ro] Hallo</p>')
        ->and($elements[1]['data']->headline)->toBe('[ro] Woche 5')
        ->and($elements[1]['data']->days[0]['day'])->toBe('[ro] Montag')
        ->and($elements[1]['data']->days[0]['from'])->toBe('08:00')
        // Nothing to translate in a date: it is kept without asking anybody.
        ->and($elements[1]['data']->days[1]['day'])->toBe('24.12.')
        ->and(ContentText::plainText($this->content->fresh(), 'ro', withName: true))->toContain('[ro] Schichtplan', '[ro] Hallo', '[ro] Montag')
        ->and(ContentText::plainText($this->content->fresh()))->not->toContain('[');
});

it('only has changed texts translated again and shows the original until then', function (): void {
    $this->service->sync($this->content);
    $this->translator->calls = [];

    $this->service->sync($this->content);
    expect($this->translator->calls)->toBe([]);

    $this->text->update(['data' => ['text' => ['de' => '<p>Moin</p>']]]);

    expect(($this->render)('ro')[0]['data']->text)->toBe('<p>Moin</p>')
        ->and(($this->render)('ro')[1]['data']->headline)->toBe('[ro] Woche 5');

    $this->service->sync($this->content);

    expect($this->translator->calls)->toBe([['to' => 'en', 'sources' => ['<p>Moin</p>']], ['to' => 'ro', 'sources' => ['<p>Moin</p>']]])
        ->and(($this->render)('ro')[0]['data']->text)->toBe('<p>[ro] Moin</p>');
});

it('keeps a correction by hand until the original changes', function (): void {
    $this->service->sync($this->content);
    $key = 'content:' . $this->content->id . ':name';
    $this->service->correct($this->content, 'ro', $key, 'Program');
    $this->service->sync($this->content);

    expect($this->content->fresh()->localizedName('ro'))->toBe('Program');

    $this->content->fresh()->update(['name' => ['de' => 'Dienstplan']]);
    expect($this->content->fresh()->localizedName('ro'))->toBe('Dienstplan');

    $this->service->sync($this->content->fresh());
    expect($this->content->fresh()->localizedName('ro'))->toBe('[ro] Dienstplan');
});

it('adopts what somebody wrote in a language before it became a translated one', function (): void {
    $this->content->update(['name' => ['de' => 'Schichtplan', 'en' => 'Rota']]);
    $this->service->sync($this->content->fresh());

    expect($this->content->fresh()->localizedName('en'))->toBe('Rota')
        ->and(ContentTranslation::query()->where(['language' => 'en', 'field' => 'name'])->firstOrFail()->is_manual)->toBeTrue();
});

it('shows the original where a translation is missing and keeps the other languages going', function (): void {
    $this->translator->answer = fn(string $to, array $texts): array => $to === 'en'
        ? throw new RuntimeException('down')
        : array_slice(array_map(fn($text): string => '[ro] ' . $text->source, $texts), 0, 1, true);

    expect(fn() => $this->service->sync($this->content))->toThrow(RuntimeException::class)
        ->and($this->content->fresh()->localizedName('ro'))->toBe('[ro] Schichtplan')
        ->and($this->content->fresh()->localizedName('en'))->toBe('Schichtplan')
        ->and(($this->render)('ro')[0]['data']->text)->toBe('<p>Hallo</p>')
        ->and($this->service->isComplete($this->content))->toBeFalse();
});

it('fails at once while the translator is not available', function (): void {
    $this->translator->answer = fn() => throw new TranslationUnavailableException('budget used up');

    $job = (new TranslateContent($this->content->id))->withFakeQueueInteractions();
    $job->handle($this->service);

    $job->assertFailedWith(TranslationUnavailableException::class);
    expect(ContentTranslation::query()->whereNot('text', '24.12.')->count())->toBe(0);
});

it('tells in the dialog why a text is not translated, until the next attempt', function (): void {
    $this->translator->answer = fn() => throw new TranslationUnavailableException('zz no access');
    (new TranslateContent($this->content->id))->handle($this->service);

    $dialog = Livewire::test('content::content-translations-modal', ['contentType' => ZzDocument::TYPE, 'recordId' => $this->document->id])
        ->assertSee('zz no access')
        ->assertDontSee(__('Being translated'))
        ->assertDontSeeHtml('wire:poll');

    Queue::fake();
    $dialog->call('translateAgain')
        ->assertDontSee('zz no access')
        ->assertSee(__('Being translated'))
        ->assertSeeHtml('wire:poll');

    // A text the translator left out is no success either.
    $this->translator->answer = fn(string $to, array $texts): array => array_slice(array_map(fn(): string => 'Text', $texts), 1);
    $this->service->sync($this->content);
    expect($this->service->lastFailure($this->content))->not->toBeNull();

    $this->translator->answer = null;
    $this->service->sync($this->content);
    expect($this->service->lastFailure($this->content))->toBeNull();
});

it('never stores markup the original could not have', function (): void {
    $this->translator->answer = fn(string $to, array $texts): array => array_map(fn(): string => '<p onclick="x()">A</p><script>alert(1)</script>', $texts);
    $this->service->sync($this->content);

    expect(($this->render)('ro')[0]['data']->text)->toBe('<p>A</p>');
});

it('forgets the translations of an element that is gone', function (): void {
    $this->service->sync($this->content);
    $this->plan->delete();
    $this->service->sync($this->content);

    expect(ContentTranslation::query()->where('language', 'ro')->pluck('owner_type')->sort()->values()->all())->toBe(['content', 'content_element']);
});

it('queues a content once it or one of its parts is saved, only where a language is translated', function (): void {
    Queue::fake();
    $this->text->update(['data' => ['text' => ['de' => '<p>Neu</p>']]]);
    Queue::assertPushed(TranslateContent::class, fn(TranslateContent $job): bool => $job->contentId === $this->content->id);

    Queue::fake();
    app(ContentCollectionService::class)->find($this->plan, 'days')->rows()->first()->update(['data' => ['day' => ['de' => 'Dienstag']]]);
    Queue::assertPushed(TranslateContent::class, fn(TranslateContent $job): bool => $job->contentId === $this->content->id);

    ContentLanguage::query()->update(['is_translated' => false]);
    Noerd\Content\Support\ContentLanguageCodes::clearCache();
    Queue::fake();
    $this->content->fresh()->update(['name' => ['de' => 'X']]);
    Queue::assertNotPushed(TranslateContent::class);
});

it('queues the contents of a tenant when a language starts being translated, and whatever is outdated', function (): void {
    Queue::fake();
    ContentLanguage::create(['tenant_id' => $this->tenantId, 'code' => 'bg', 'name' => 'Български', 'is_active' => true, 'is_translated' => true]);
    Queue::assertPushed(TranslateTenantContents::class);

    $this->artisan('content:translate')->expectsOutput('Queued 1 content(s).')->assertSuccessful();

    $this->service->sync($this->content);
    $this->artisan('content:translate')->expectsOutput('Queued 0 content(s).')->assertSuccessful();
    $this->artisan('content:translate', ['--fresh' => true, '--language' => 'bg'])->expectsOutput('Queued 1 content(s).')->assertSuccessful();

    expect($this->content->fresh()->localizedName('bg'))->toBe('Schichtplan')
        ->and($this->content->fresh()->localizedName('ro'))->toBe('[ro] Schichtplan');
});

it('lets nobody write in a translated language while readers may choose it', function (): void {
    $source = ContentLanguageSource::Content;

    expect($source->codes())->toBe(['de', 'en', 'ro'])
        ->and($source->writingCodes())->toBe(['de'])
        ->and($source->resolveFor($this->tenantId, 'ro'))->toBe('ro');

    session([SetupLanguage::SESSION_KEY => 'ro']);
    expect($source->selectedCode())->toBe('de');

    Livewire::test('content::content-language-switcher')->call('setLanguage', 'ro')->assertNotDispatched('languageChanged');
});

it('writes every language while no module translates', function (): void {
    app()->forgetInstance(ContentTranslator::class);

    expect(ContentLanguageSource::Content->writingCodes())->toBe(['de', 'en', 'ro']);
});

it('only takes a language the admin panel does not have as a translated one', function (): void {
    $form = Livewire::test('content::content-language-detail')
        ->set('detailData.code', 'bg')
        ->set('detailData.name', 'Български')
        ->set('detailData.is_translated', false)
        ->call('store')
        ->assertHasErrors('detailData.is_translated');

    $form->set('detailData.is_translated', true)->call('store')->assertHasNoErrors();

    expect(ContentLanguage::query()->where('code', 'bg')->firstOrFail()->is_translated)->toBeTrue();

    // A language added in the form never takes the default away.
    expect(ContentLanguage::query()->where('is_default', true)->pluck('code')->all())->toBe(['de']);

    ContentLanguage::query()->where('code', 'ro')->firstOrFail()->update(['is_default' => true]);
    expect(ContentLanguage::query()->where('code', 'ro')->firstOrFail()->is_translated)->toBeFalse();
});

it('shows the translations next to the original and stores corrections', function (): void {
    $this->service->sync($this->content);

    $dialog = Livewire::test('content::content-translations-modal', ['contentType' => ZzDocument::TYPE, 'recordId' => $this->document->id])
        ->call('selectLanguage', 'ro')
        ->assertSee('Schichtplan')
        ->assertSet('texts.0', '[ro] Schichtplan')
        ->set('texts.0', 'Program')
        ->call('save')
        ->assertHasNoErrors();

    $rows = $this->service->rowsOf($this->content, 'ro');
    expect($rows->where('is_manual', true)->pluck('text')->all())->toBe(['Program']);

    // The original changed while somebody was correcting.
    $dialog->set('texts.0', 'Program nou');
    $this->content->fresh()->update(['name' => ['de' => 'Dienstplan']]);
    $dialog->call('save')->assertHasErrors('texts.0');
    expect($this->content->fresh()->localizedName('ro'))->toBe('Dienstplan');

    Queue::fake();
    $dialog->call('translateAgain');
    Queue::assertPushed(TranslateContent::class);
    expect($this->service->pending($this->content->fresh(), 'ro'))->toHaveCount(5);
});

it('opens the translations of own records only', function (): void {
    $foreign = createNoerdUserForApp('ZZCONTENT');
    $record = Noerd\Support\TenantContext::run((int) $foreign->selected_tenant_id, fn() => ZzDocument::create(['tenant_id' => $foreign->selected_tenant_id, 'name' => ['de' => 'Geheim']]));
    // The fixture of the other tenant selects it.
    Noerd\Helpers\TenantHelper::setSelectedTenantId($this->tenantId);

    Livewire::test('content::content-translations-modal', ['contentType' => ZzDocument::TYPE, 'recordId' => $record->id])->assertNotFound();
    Livewire::test('content::content-translations-modal', ['contentType' => 'zz.unknown', 'recordId' => $this->document->id])->assertNotFound();
});

it('lets a person without write access read but not correct', function (): void {
    actingAsNoerdUserForApp('ZZCONTENT', profile: Profile::ReadOnly);
    $tenantId = (int) auth('noerd')->user()->selected_tenant_id;
    ContentLanguage::query()->where('code', 'de')->firstOrFail()->update(['is_default' => true]);
    ContentLanguage::query()->where('code', 'en')->firstOrFail()->update(['is_translated' => true]);
    $record = ZzDocument::create(['tenant_id' => $tenantId, 'name' => ['de' => 'Plan']]);

    Livewire::test('content::content-translations-modal', ['contentType' => ZzDocument::TYPE, 'recordId' => $record->id])
        ->assertOk()
        ->set('texts.0', 'Plan!')
        ->call('save')
        ->assertForbidden();
});
