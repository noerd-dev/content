<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | A content language may be TRANSLATED instead of written: nobody writes a text
 | in it, a translator fills `content_translations` from the default language.
 | One row per text of a content (its name, a field of an element or of a
 | Content Collection entry) and language. `source_hash` is the text it was
 | translated from: as soon as that changes, the row no longer counts.
 |
 | Every existing language stays a written one.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('content_languages', 'is_translated')) {
            Schema::table('content_languages', function (Blueprint $table): void {
                $table->boolean('is_translated')->default(false)->after('is_default');
            });
        }

        if (! Schema::hasTable('content_translations')) {
            Schema::create('content_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
                $table->string('owner_type', 40);
                $table->unsignedBigInteger('owner_id');
                $table->string('field', 100);
                $table->string('language', 10);
                $table->char('source_hash', 64);
                $table->longText('text');
                $table->boolean('is_manual')->default(false);
                $table->timestamps();

                $table->unique(['owner_type', 'owner_id', 'field', 'language'], 'content_translations_text_unique');
                $table->index(['content_id', 'language']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');

        if (Schema::hasColumn('content_languages', 'is_translated')) {
            Schema::table('content_languages', function (Blueprint $table): void {
                $table->dropColumn('is_translated');
            });
        }
    }
};
