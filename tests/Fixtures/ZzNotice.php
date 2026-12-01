<?php

declare(strict_types=1);

namespace Noerd\Content\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Noerd\Traits\BelongsToTenant;

/**
 * A record of a made-up module with a field of type `content`
 * (`body_content_id`) — a legal text of a shop, the body of a message.
 */
class ZzNotice extends Model
{
    use BelongsToTenant;

    public const string TYPE = 'zz.notice';

    protected $guarded = [];

    protected $table = 'zz_notices';
}
