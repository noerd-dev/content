<?php

declare(strict_types=1);

namespace Noerd\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Models\Tenant;

class ContentLanguageFactory extends Factory
{
    protected $model = ContentLanguage::class;

    public function definition(): array
    {
        // content_languages is unique per (tenant_id, code): the codes are dealt
        // deterministically from a fixed pool.
        static $sequence = 0;
        $pool = ['pl', 'fr', 'es', 'it', 'nl', 'da', 'sv', 'pt', 'cs', 'fi', 'hu', 'no', 'ro', 'tr', 'uk'];
        $code = $pool[$sequence++ % count($pool)];

        return [
            'tenant_id' => Tenant::factory(),
            'code' => $code,
            'name' => mb_strtoupper($code),
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 10,
        ];
    }

    public function code(string $code, ?string $name = null): static
    {
        return $this->state(fn() => ['code' => $code, 'name' => $name ?? mb_strtoupper($code)]);
    }

    public function default(): static
    {
        return $this->state(fn() => ['is_active' => true, 'is_default' => true]);
    }
}
