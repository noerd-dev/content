<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Noerd\Content\Models\Content;
use Noerd\Content\Support\ContentFields;
use Noerd\Content\Support\ContentText;
use Noerd\Content\Tests\Fixtures\ZzDocument;
use Noerd\Content\Tests\Fixtures\ZzNotice;
use Noerd\Content\Tests\Traits\CreatesContentFixtures;
use Noerd\Services\FieldTypeRegistry;

uses(Noerd\Content\Tests\TestCase::class, RefreshDatabase::class, CreatesContentFixtures::class);

/*
 | The field type `content`: several texts of one record, each in a content
 | of its own — written when the hosting detail saved its record.
 */
beforeEach(function (): void {
    $this->user = actingAsNoerdUserForApp('ZZCONTENT');
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->registerZzTypes();
    $this->notice = ZzNotice::create(['tenant_id' => $this->tenantId, 'title' => 'Imprint']);
});

function zzContentField(object $test, ?int $ownerId, string $type = ZzNotice::TYPE, string $owner = ZzNotice::class): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test('content::content-field', [
        'ownerClass' => $owner,
        'ownerId' => $ownerId,
        'column' => 'body_content_id',
        'contentType' => $type,
        'label' => 'Body',
        'host' => 'zz::notice-detail',
    ]);
}

it('is a registered field type', function (): void {
    expect(app(FieldTypeRegistry::class)->has('content'))->toBeTrue();
});

it('writes the document into a content of the record field once the host stored the record', function (): void {
    zzContentField($this, $this->notice->id)
        ->set('contentDocumentDraft', ['language' => 'en', 'sections' => [['kind' => 'text', 'uid' => 'n1', 'html' => '<h2>Imprint</h2><p>ACME Ltd.</p>']]])
        ->dispatch('detailStored-zz::notice-detail', modelId: $this->notice->id);

    $content = ContentFields::for($this->notice, 'body_content_id');

    expect($content)->not->toBeNull()
        ->and($content->type)->toBe(ZzNotice::TYPE)
        ->and($content->extension()?->is($this->notice))->toBeTrue()
        ->and($this->notice->fresh()->body_content_id)->toBe($content->id)
        ->and(ContentText::plainText($content))->toBe("Imprint\n\nACME Ltd.");
});

it('writes a new record once the host created it', function (): void {
    $fresh = ZzNotice::create(['tenant_id' => $this->tenantId]);

    zzContentField($this, null)
        ->set('contentDocumentDraft', ['language' => 'en', 'sections' => [['kind' => 'text', 'uid' => 'n1', 'html' => '<p>New</p>']]])
        ->dispatch('detailStored-zz::notice-detail', modelId: $fresh->id);

    expect(ContentText::plainText(ContentFields::for($fresh, 'body_content_id')))->toBe('New');
});

it('keeps writing into the record own content, whatever the column was set to', function (): void {
    $foreign = Content::query()->create(['tenant_id' => $this->tenantId, 'type' => ZzNotice::TYPE]);
    $this->notice->update(['body_content_id' => $foreign->id]);

    zzContentField($this, $this->notice->id)
        ->set('contentDocumentDraft', ['language' => 'en', 'sections' => [['kind' => 'text', 'uid' => 'n1', 'html' => '<p>Mine</p>']]])
        ->dispatch('detailStored-zz::notice-detail', modelId: $this->notice->id);

    expect($foreign->elements()->count())->toBe(0)
        ->and($this->notice->fresh()->body_content_id)->not->toBe($foreign->id);
});

it('refuses a content type that is not registered for the owner model', function (): void {
    zzContentField($this, $this->notice->id, ZzDocument::TYPE)->assertForbidden();
    zzContentField($this, $this->notice->id, 'zz.unknown')->assertForbidden();
});

it('keeps owner, column and type on the server', function (): void {
    $component = zzContentField($this, $this->notice->id);

    expect(fn() => $component->set('column', 'title'))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn() => $component->set('contentType', ZzDocument::TYPE))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('writes nothing of a record of another tenant', function (): void {
    $other = actingAsNoerdUserForApp('ZZCONTENT');

    zzContentField($this, null)
        ->set('contentDocumentDraft', ['language' => 'en', 'sections' => [['kind' => 'text', 'uid' => 'n1', 'html' => '<p>Planted</p>']]])
        ->dispatch('detailStored-zz::notice-detail', modelId: $this->notice->id);

    expect(Content::query()->acrossTenants()->where('owner_type', $this->notice->getMorphClass())->exists())->toBeFalse()
        ->and((int) $other->selected_tenant_id)->not->toBe($this->tenantId);
});
