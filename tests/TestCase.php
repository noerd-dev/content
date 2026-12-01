<?php

declare(strict_types=1);

namespace Noerd\Content\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Providers\ContentServiceProvider;
use Noerd\Content\Support\ContentLanguageCodes;
use Noerd\Testing\ModuleTestCase;

/**
 * The standalone testbench setup of the core plus noerd/content ALONE — no
 * CMS, no media module: what the suite proves works without them.
 *
 * Two runtime fixture tables stand in for the records of a module: a
 * document that extends a content (`zz_documents`, ExtendsContent) and a
 * record with a field of type `content` (`zz_notices.body_content_id`).
 */
abstract class TestCase extends ModuleTestCase
{
    protected array $moduleProviders = [
        ContentServiceProvider::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        ContentLanguageCodes::clearCache();
        FieldHelper::clearCache();

        if (! Schema::hasTable('zz_documents')) {
            Schema::create('zz_documents', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('content_id')->nullable()->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('zz_notices')) {
            Schema::create('zz_notices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('title')->nullable();
                $table->unsignedBigInteger('body_content_id')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            ContentLanguageCodes::clearCache();
            FieldHelper::clearCache();
        }
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.url', 'http://localhost');
        $app['config']->set('content.elements_path', null);
    }
}
