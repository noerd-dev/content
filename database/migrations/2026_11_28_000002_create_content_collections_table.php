<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | Content Collections: the repeatable entries of one field (an element with
 | five work days, the slides of a slider). A collection belongs to exactly
 | one owner and field — `owner_type` is a key of the ContentCollectionOwners
 | registry (`content_element`, `content_collection_row`, `cms.page`, …), never
 | a class name — and keeps a copy of its row schema (`fields`).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('content_collections')) {
            Schema::create('content_collections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('owner_type', 64);
                $table->unsignedBigInteger('owner_id');
                $table->string('owner_field');
                $table->string('name')->nullable();
                $table->json('fields')->nullable();
                $table->timestamps();

                $table->unique(['owner_type', 'owner_id', 'owner_field']);
                $table->index(['tenant_id', 'owner_type']);
            });
        }

        if (! Schema::hasTable('content_collection_rows')) {
            Schema::create('content_collection_rows', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('content_collection_id')->constrained('content_collections')->cascadeOnDelete();
                $table->integer('sort')->default(0);
                $table->boolean('is_active')->default(true);
                $table->json('data')->nullable();
                $table->timestamps();

                $table->index(['content_collection_id', 'sort']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_collection_rows');
        Schema::dropIfExists('content_collections');
    }
};
