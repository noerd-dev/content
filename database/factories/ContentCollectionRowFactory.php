<?php

declare(strict_types=1);

namespace Noerd\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Noerd\Content\Models\ContentCollection;
use Noerd\Content\Models\ContentCollectionRow;

/**
 * @extends Factory<ContentCollectionRow>
 */
class ContentCollectionRowFactory extends Factory
{
    protected $model = ContentCollectionRow::class;

    public function definition(): array
    {
        return [
            'content_collection_id' => ContentCollection::factory(),
            'tenant_id' => fn(array $attributes): int => (int) ContentCollection::query()->acrossTenants()->find($attributes['content_collection_id'])?->tenant_id,
            'sort' => 0,
            'is_active' => true,
            'data' => ['title' => $this->faker->sentence(3)],
        ];
    }
}
