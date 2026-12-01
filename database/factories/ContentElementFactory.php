<?php

declare(strict_types=1);

namespace Noerd\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentElement;

/**
 * @extends Factory<ContentElement>
 */
class ContentElementFactory extends Factory
{
    protected $model = ContentElement::class;

    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'element_key' => 'text_block_1_column',
            'sort' => 0,
            'data' => [],
        ];
    }
}
