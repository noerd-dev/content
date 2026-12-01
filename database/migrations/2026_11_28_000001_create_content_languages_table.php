<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 | The languages contents are written in — its own list per tenant, next to the
 | backend's languages (setup_languages) and the website's (cms_languages).
 |
 | Until now a content type either followed the website languages (website
 | pages) or the backend's languages (an intranet page, an article of the
 | employee portal). So that those contents stay readable in exactly the
 | languages they were written in, every tenant starts with a copy of its
 | backend languages; a tenant without any gets English (default) and German.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('content_languages')) {
            Schema::create('content_languages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('code', 10);
                $table->string('name', 100);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['tenant_id', 'code']);
            });
        }

        $now = now();
        $seeded = DB::table('content_languages')->distinct()->pluck('tenant_id')->map(fn($id): int => (int) $id)->all();
        $hasSetupLanguages = Schema::hasTable('setup_languages');

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $tenantId = (int) $tenantId;

            if (in_array($tenantId, $seeded, true)) {
                continue;
            }

            $rows = $hasSetupLanguages
                ? DB::table('setup_languages')->where('tenant_id', $tenantId)
                    ->orderBy('is_default', 'desc')->orderBy('sort_order')
                    ->get(['code', 'name', 'is_active', 'is_default', 'sort_order'])
                    ->map(fn(object $row): array => (array) $row)
                    ->all()
                : [];

            if ($rows === []) {
                $rows = [
                    ['code' => 'en', 'name' => 'English', 'is_active' => true, 'is_default' => true, 'sort_order' => 0],
                    ['code' => 'de', 'name' => 'Deutsch', 'is_active' => true, 'is_default' => false, 'sort_order' => 1],
                ];
            }

            $hasDefault = collect($rows)->contains(fn(array $row): bool => (bool) $row['is_default'] && (bool) $row['is_active']);

            foreach (array_values($rows) as $position => $row) {
                DB::table('content_languages')->insert([
                    'tenant_id' => $tenantId,
                    'code' => (string) $row['code'],
                    'name' => (string) $row['name'],
                    'is_active' => (bool) $row['is_active'],
                    'is_default' => $hasDefault ? (bool) $row['is_default'] : $position === 0,
                    'sort_order' => (int) $row['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_languages');
    }
};
