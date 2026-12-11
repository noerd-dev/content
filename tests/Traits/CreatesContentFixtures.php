<?php

declare(strict_types=1);

namespace Noerd\Content\Tests\Traits;

use Illuminate\Support\Facades\File;
use Noerd\Content\Helpers\FieldHelper;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Tests\Fixtures\ZzDocument;
use Noerd\Content\Tests\Fixtures\ZzNotice;

/**
 * The fixtures of the standalone suite: the two made-up content types and a
 * throwaway element `zz_shift_plan` with a Content Collection field `days`
 * (written into a throwaway module folder that element discovery scans, and
 * removed again).
 */
trait CreatesContentFixtures
{
    private bool $zzContentFixtureDirCreated = false;

    protected function registerZzTypes(bool|array $documentElements = true): void
    {
        $registry = app(ContentTypeRegistry::class);
        $registry->register(key: ZzDocument::TYPE, label: 'Zz Document', modelClass: ZzDocument::class, elements: $documentElements);
        $registry->register(key: ZzNotice::TYPE, label: 'Zz Notice', modelClass: ZzNotice::class, elements: false);
    }

    protected function createShiftPlanElement(): void
    {
        $dir = base_path('app-modules/zz-content-fixtures/resources/views/components/elements');

        if (! is_dir(dirname($dir, 4))) {
            $this->zzContentFixtureDirCreated = true;
        }

        File::ensureDirectoryExists($dir);
        File::put($dir . '/zz-shift-plan.blade.php', "<div>{{ \$element->headline ?? '' }}</div>\n");
        File::put($dir . '/zz-shift-plan.yml', <<<'YAML'
            title: 'Shift plan'
            group: 'Zz Test'
            contentTypes:
              - zz.document
            fields:
              - name: detailData.headline
                label: Headline
                type: translatableText
              - name: detailData.days
                label: Work days
                type: elementCollection
                fields:
                  - name: day
                    label: Day
                    type: translatableText
                  - name: from
                    label: From
                    type: time
                  - name: until
                    label: Until
                    type: time
            YAML);
        FieldHelper::clearCache();
    }

    /**
     * A throwaway element `zz_attachment` with a file field for PDFs only.
     */
    protected function createAttachmentElement(): void
    {
        $dir = base_path('app-modules/zz-content-fixtures/resources/views/components/elements');
        File::ensureDirectoryExists($dir);
        File::put($dir . '/zz-attachment.blade.php', "<div></div>\n");
        File::put($dir . '/zz-attachment.yml', <<<'YAML'
            title: 'Attachment'
            group: 'Zz Test'
            contentTypes:
              - zz.document
            fields:
              - name: detailData.file
                label: File
                type: media
                extensions:
                  - PDF
            YAML);
        FieldHelper::clearCache();
    }

    protected function removeContentFixtures(): void
    {
        if ($this->zzContentFixtureDirCreated) {
            File::deleteDirectory(base_path('app-modules/zz-content-fixtures'));
            $this->zzContentFixtureDirCreated = false;
        }

        FieldHelper::clearCache();
    }
}
