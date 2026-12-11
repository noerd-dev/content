<?php

declare(strict_types=1);

namespace Noerd\Content\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One text of a content in a language nobody writes in
 * (`content_languages.is_translated`): `owner_type`/`owner_id`/`field` name the
 * text (TranslatableText), `source_hash` the original it belongs to. A row
 * whose original changed no longer counts. `is_manual` marks a text a person
 * corrected: it is never overwritten while the original stays.
 *
 * Like an element the row carries no tenant — it is reached through its
 * content, whose tenant scope guards it. Read and written through
 * ContentTranslations only.
 */
class ContentTranslation extends Model
{
    protected $guarded = [];

    protected $table = 'content_translations';

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_manual' => 'boolean',
        ];
    }
}
