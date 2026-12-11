<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Noerd\Content\Database\Factories\ContentFactory;
use Noerd\Content\Services\ContentTranslations;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\LanguageMap;
use Noerd\Content\Support\TranslatableText;
use Noerd\Traits\BelongsToTenant;

/**
 * The shared base of every page-like record: a name and the elements. What only
 * one kind of content needs lives in its extension table (cms_pages, or a
 * table of the module that adds the type), which points here through
 * content_id and uses the ExtendsContent concern. `type` is the key of the ContentTypeRegistry.
 *
 * A content written through the field type `content` has no extension table:
 * it belongs to the field of a record (`owner_type`, `owner_id`,
 * `owner_field` — a legal text of a shop, the body of a message), and
 * extension() answers that record.
 *
 * Object permissions are checked on the EXTENSION model (a page, an article,
 * the owner record), never on the content: a content is never edited on its
 * own.
 */
class Content extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $guarded = [];

    protected $table = 'contents';

    public function elements(): HasMany
    {
        return $this->hasMany(ContentElement::class)->orderBy('sort');
    }

    /**
     * The texts of this content in the languages nobody writes in — read
     * through ContentTranslations. A list eager-loads them for ONE language
     * (`['content.translations' => fn ($query) => $query->where('language', …)]`).
     */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentTranslation::class);
    }

    /**
     * The extension record of this content (a cms Page, a record of another module, …), or
     * null when the type is not registered or the record is gone.
     */
    public function extension(): ?Model
    {
        if ($this->owner_type !== null && $this->owner_type !== '') {
            return $this->owner();
        }

        $type = app(ContentTypeRegistry::class)->forType((string) $this->type);

        if (! $type) {
            return null;
        }

        $query = $type->modelClass::query();
        $model = $query->getModel();

        // Only a record of the content's own tenant extends it — named
        // explicitly, so it resolves outside that tenant's context too. Only the
        // tenant filter is lifted: a trashed record extends nothing.
        $query = method_exists($model, 'scopeOfTenant')
            ? $query->ofTenant((int) $this->tenant_id)
            : $query->withoutGlobalScopes()->where($model->qualifyColumn('tenant_id'), $this->tenant_id);

        return $query
            ->where($model->qualifyColumn('content_id'), $this->getKey())
            ->first();
    }

    /**
     * The record whose field holds this content (field type `content`), of
     * the content's own tenant — null for a content an extension table
     * extends, an unknown class or a record that is gone.
     */
    public function owner(): ?Model
    {
        if (! $this->owner_type || ! $this->owner_id) {
            return null;
        }

        $class = Relation::getMorphedModel((string) $this->owner_type) ?? (string) $this->owner_type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        $query = $class::query();
        $model = $query->getModel();

        if (method_exists($model, 'scopeOfTenant')) {
            $query = $query->ofTenant((int) $this->tenant_id);
        } elseif ($model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'tenant_id')) {
            $query = $query->withoutGlobalScopes()->where($model->qualifyColumn('tenant_id'), $this->tenant_id);
        }

        return $query->whereKey($this->owner_id)->first();
    }

    /**
     * The name in the given language — its translation for a language nobody
     * writes in —, falling back to the default language of the content's type
     * and then to the first filled one.
     */
    public function localizedName(?string $language = null): string
    {
        $names = $this->name;
        $default = null;

        if ($this->tenant_id !== null) {
            $default = app(ContentTypeRegistry::class)->languageSource((string) $this->type)->codesFor((int) $this->tenant_id)[0] ?? null;

            if ($language !== null && $language !== $default) {
                $names = app(ContentTranslations::class)->reader($this, $language)?->map(TranslatableText::CONTENT, (int) $this->getKey(), 'name', $names) ?? $names;
            }
        }

        return LanguageMap::read($names, ...array_filter([$language, $default]));
    }

    protected static function newFactory(): ContentFactory
    {
        return ContentFactory::new();
    }

    protected static function booted(): void
    {
        // The elements would cascade away through the foreign key — past
        // their model hooks, leaving their Content Collections behind.
        static::deleting(function (self $content): void {
            $content->elements()->get()->each->delete();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'array',
            'custom_attributes' => 'array',
        ];
    }
}
