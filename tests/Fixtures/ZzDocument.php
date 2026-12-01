<?php

declare(strict_types=1);

namespace Noerd\Content\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Noerd\Content\Concerns\ExtendsContent;
use Noerd\Traits\BelongsToTenant;

/**
 * A record of a made-up module that extends a content — a message, an
 * intranet page.
 */
class ZzDocument extends Model
{
    use BelongsToTenant;
    use ExtendsContent;

    public const string TYPE = 'zz.document';

    protected $guarded = [];

    protected $table = 'zz_documents';

    public static function contentType(): string
    {
        return self::TYPE;
    }
}
