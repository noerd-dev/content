<?php

declare(strict_types=1);

namespace Noerd\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Noerd\Content\Models\ContentCollection;

/**
 * @extends Factory<ContentCollection>
 */
class ContentCollectionFactory extends Factory
{
    protected $model = ContentCollection::class;

    public function definition(): array
    {
        return [
            'owner_type' => 'content_element',
            'owner_id' => 1,
            'owner_field' => 'items',
            'name' => $this->faker->words(2, true),
            'fields' => [
                ['name' => 'detailData.title', 'label' => 'Title', 'type' => 'text', 'colspan' => 12],
            ],
        ];
    }
}
