<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | The shared base of every content: `contents` (type, name) and its
 | `content_elements`. Each table is created only while it is missing — an
 | installation that ran noerd/cms before noerd/content existed carries both,
 | and an installation whose CMS still has `cms_page_elements` gets
 | `content_elements` from the CMS migration that renames it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('contents')) {
            Schema::create('contents', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('type', 64);
                $table->json('name')->nullable();
                $table->json('custom_attributes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'type']);

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('content_elements') && ! Schema::hasTable('cms_page_elements')) {
            Schema::create('content_elements', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('content_id');
                $table->string('element_key');
                $table->unsignedInteger('sort')->default(0);
                $table->json('data')->nullable();
                $table->timestamps();

                $table->index(['content_id', 'sort']);
                $table->foreign('content_id')->references('id')->on('contents')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        // The tables may predate this package (noerd/cms) — they stay.
    }
};
