<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Services\ContentCollectionService;
use Noerd\Content\Services\ContentRenderer;
use Noerd\Content\Support\ContentText;
use Noerd\Content\Tests\Fixtures\ZzDocument;
use Noerd\Content\Tests\Traits\CreatesContentFixtures;
use Noerd\Enums\Profile;
use Noerd\Helpers\NoerdAuth;

uses(Noerd\Content\Tests\TestCase::class, RefreshDatabase::class, CreatesContentFixtures::class);

/*
 | Content Collections without the CMS: an element with five work days of a
 | shift plan, written in the content editor, rendered, and read as the text
 | of a push message.
 */
beforeEach(function (): void {
    $this->user = actingAsNoerdUserForApp('ZZCONTENT');
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->registerZzTypes();
    $this->createShiftPlanElement();

    $this->document = ZzDocument::create(['tenant_id' => $this->tenantId, 'name' => ['de' => 'Schichtplan']]);
    $this->element = ContentElement::create(['content_id' => $this->document->content_id, 'element_key' => 'zz_shift_plan', 'sort' => 0, 'data' => ['headline' => ['de' => 'KW 49']]]);
});

afterEach(function (): void {
    $this->removeContentFixtures();
});

function zzWorkDays(object $test): ContentCollection
{
    $days = [];
    foreach (['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag'] as $day) {
        $days[] = ['day' => ['de' => $day], 'from' => '08:00', 'until' => '16:00'];
    }

    return app(ContentCollectionService::class)->importItems($test->element, 'days', $days);
}

it('creates the collection of an element from its YAML with five entries', function (): void {
    $collection = zzWorkDays($this);

    expect($collection->owner_type)->toBe('content_element')
        ->and($collection->name)->toBe('Work days Shift plan')
        ->and(array_column($collection->fields, 'name'))->toBe(['detailData.day', 'detailData.from', 'detailData.until'])
        ->and($collection->rows()->count())->toBe(5);
});

it('creates nothing for a field the element does not declare', function (): void {
    expect(app(ContentCollectionService::class)->ensure($this->element, 'headline'))->toBeNull()
        ->and(ContentCollection::query()->count())->toBe(0);
});

it('renders the entries into the element and reads them as text', function (): void {
    zzWorkDays($this);

    $elements = app(ContentRenderer::class)->processPageElements($this->document->ownContent(), 'de');

    expect($elements[0]['data']->days)->toHaveCount(5)
        ->and($elements[0]['data']->days[0])->toBe(['day' => 'Montag', 'from' => '08:00', 'until' => '16:00'])
        ->and(ContentText::plainText($this->document->ownContent()))->toBe("KW 49\n\n- Montag · 08:00 · 16:00\n- Dienstag · 08:00 · 16:00\n- Mittwoch · 08:00 · 16:00\n- Donnerstag · 08:00 · 16:00\n- Freitag · 08:00 · 16:00");
});

it('copies the entries with a copied record and deletes them with the element', function (): void {
    $collection = zzWorkDays($this);

    $copy = $this->document->replicate();
    $copy->save();
    $copied = app(ContentCollectionService::class)->find($copy->elements()->first(), 'days');

    expect($copied?->id)->not->toBe($collection->id)
        ->and($copied->rows()->count())->toBe(5);

    $this->document->delete();

    expect(ContentCollection::query()->find($collection->id))->toBeNull()
        ->and(ContentCollectionRow::query()->where('content_collection_id', $collection->id)->count())->toBe(0)
        ->and($copied->fresh())->not->toBeNull();
});

it('counts and opens the entries from the document editor of the record', function (): void {
    zzWorkDays($this);
    $service = app(Noerd\Content\Services\ContentDocumentService::class);

    expect($service->collectionCounts($service->load($this->document->ownContent())))->toBe(['r' . $this->element->id => ['days' => 5]]);
});

it('edits the entries through the screens, guarded by the record', function (): void {
    $collection = zzWorkDays($this);
    $row = $collection->rows()->first();

    Livewire::test('content::content-collection-rows-list', ['contentCollectionId' => $collection->id])
        ->assertSee('Dienstag');

    Livewire::test('content::content-collection-row-detail', ['modelId' => $row->id, 'contentCollectionId' => $collection->id])
        ->assertSet('detailData.day.de', 'Montag')
        ->set('detailData.until', '14:00')
        ->call('store')
        ->assertHasNoErrors();

    expect($row->fresh()->data['until'])->toBe('14:00');

    // Another tenant sees nothing of it.
    actingAsNoerdUserForApp('ZZCONTENT');

    Livewire::test('content::content-collection-rows-list', ['contentCollectionId' => $collection->id])->assertForbidden();
    Livewire::test('content::content-collection-row-detail', ['modelId' => $row->id, 'contentCollectionId' => $collection->id])->assertForbidden();
});

it('stores nothing for a reader who may not write the record', function (): void {
    $collection = zzWorkDays($this);
    $row = $collection->rows()->first();
    $this->user->tenants()->updateExistingPivot($this->tenantId, ['profile_key' => Profile::ReadOnly->value]);
    $this->user->unsetRelation('tenants');
    $this->actingAs($this->user->fresh(), NoerdAuth::guardName());

    Livewire::test('content::content-collection-row-detail', ['modelId' => $row->id, 'contentCollectionId' => $collection->id])
        ->set('detailData.until', '23:00')
        ->call('store')
        ->call('copy')
        ->call('delete');

    expect($row->fresh()->data['until'])->toBe('16:00')
        ->and($collection->rows()->count())->toBe(5);
});
