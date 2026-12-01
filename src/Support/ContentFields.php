<?php

declare(strict_types=1);

namespace Noerd\Content\Support;

use Illuminate\Database\Eloquent\Model;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Services\ContentDocumentService;
use Noerd\Support\HtmlSanitizer;
use Noerd\Support\TenantContext;

/**
 * The contents written through the field type `content`: a record keeps one
 * content per field in a `{x}_content_id` column, and the content names the
 * record and field it belongs to (`owner_type`, `owner_id`, `owner_field`).
 * The owner columns are the truth — read a field's content through for(),
 * never by trusting the column alone.
 */
final class ContentFields
{
    /**
     * The content of the record's field, or null while none was written.
     */
    public static function for(Model $record, string $column): ?Content
    {
        if (! $record->getKey()) {
            return null;
        }

        return Content::query()->acrossTenants()
            ->where('tenant_id', $record->getAttribute('tenant_id'))
            ->where('owner_type', $record->getMorphClass())
            ->where('owner_id', $record->getKey())
            ->where('owner_field', $column)
            ->first();
    }

    /**
     * The content of the record's field, created when it has none yet; the
     * record's column is pointed at it.
     */
    public static function ensure(Model $record, string $column, string $contentType): Content
    {
        $content = self::for($record, $column);
        $tenantId = (int) $record->getAttribute('tenant_id');

        if ($content === null) {
            $content = TenantContext::run($tenantId, fn(): Content => Content::query()->create([
                'tenant_id' => $tenantId,
                'type' => $contentType,
                'owner_type' => $record->getMorphClass(),
                'owner_id' => $record->getKey(),
                'owner_field' => $column,
            ]));
        }

        if ((int) $record->getAttribute($column) !== (int) $content->getKey()) {
            // Quietly: the record's own save hooks already ran with its form.
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->update([$column => $content->getKey()]);
            $record->setAttribute($column, $content->getKey());
            $record->syncOriginalAttribute($column);
        }

        return $content;
    }

    /**
     * Give the record's field its content from HTML written before (a legacy
     * column, an import): the running text in the given language. Nothing
     * happens when the field has a content already or the HTML holds no text.
     */
    public static function importHtml(Model $record, string $column, string $contentType, ?string $html, string $language): ?Content
    {
        $existing = self::for($record, $column);

        if ($existing !== null || mb_trim(strip_tags((string) $html)) === '') {
            return $existing;
        }

        $content = self::ensure($record, $column, $contentType);
        ContentElement::query()->create([
            'content_id' => $content->getKey(),
            'element_key' => ContentDocumentService::TEXT_ELEMENT,
            'sort' => 0,
            'data' => ['text' => [$language => HtmlSanitizer::sanitize((string) $html)]],
        ]);

        return $content;
    }

    /**
     * The running text of a field's content in a language as sanitized HTML
     * — for a frontend that prints a text-only content (a legal text). An
     * untranslated text reads the default language of the content's type,
     * else the first language written.
     */
    public static function html(?Content $content, ?string $language = null): string
    {
        if ($content === null) {
            return '';
        }

        $language = app(ContentTypeRegistry::class)->languageSource((string) $content->type)->resolveFor((int) $content->tenant_id, $language);
        $parts = [];

        foreach ($content->elements()->get() as $element) {
            $value = $element->data['text'] ?? null;

            if (is_array($value)) {
                $written = fn(mixed $html): bool => is_string($html) && mb_trim(strip_tags($html)) !== '';
                $value = $written($value[$language] ?? null) ? $value[$language] : collect($value)->first($written);
            }

            $html = HtmlSanitizer::sanitize(is_string($value) ? $value : '');

            if (mb_trim(strip_tags($html)) !== '') {
                $parts[] = $html;
            }
        }

        return implode('', $parts);
    }

    /**
     * Delete the contents of the record's fields — when the record goes.
     */
    public static function forget(Model $record): void
    {
        if (! $record->getKey()) {
            return;
        }

        Content::query()->acrossTenants()
            ->where('owner_type', $record->getMorphClass())
            ->where('owner_id', $record->getKey())
            ->get()
            ->each
            ->delete();
    }
}
