<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | A content written through the field type `content` belongs to the field of
 | a record (`owner_type` = the record's morph class, `owner_id`, `owner_field`
 | = the `{x}_content_id` column) instead of an extension table. A content
 | extended by a record (ExtendsContent) leaves the columns empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('contents', 'owner_type')) {
            return;
        }

        Schema::table('contents', function (Blueprint $table): void {
            $table->string('owner_type')->nullable()->after('type');
            $table->unsignedBigInteger('owner_id')->nullable()->after('owner_type');
            $table->string('owner_field')->nullable()->after('owner_id');

            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('contents', 'owner_type')) {
            return;
        }

        Schema::table('contents', function (Blueprint $table): void {
            $table->dropIndex(['owner_type', 'owner_id']);
            $table->dropColumn(['owner_type', 'owner_id', 'owner_field']);
        });
    }
};
