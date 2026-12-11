<?php

declare(strict_types=1);

namespace Noerd\Content\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Exceptions\TranslationUnavailableException;
use Noerd\Content\Jobs\TranslateContent;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentCollectionRow;
use Noerd\Content\Models\ContentElement;
use Noerd\Content\Models\ContentTranslation;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\TranslatableText;
use Noerd\Content\Support\TranslatedContent;
use Noerd\Support\HtmlSanitizer;
use Throwable;

/**
 * The translations of the contents (`content_translations`): brings them up to
 * date through the bound ContentTranslator, takes corrections and answers them
 * to whoever renders a content. The ONE place that reads and writes the table.
 */
class ContentTranslations
{
    /** How long another worker may hold a content, in seconds. */
    private const int LOCK_SECONDS = 900;

    private const int LOCK_WAIT_SECONDS = 300;

    private const int FAILURE_DAYS = 7;

    public function __construct(
        private readonly ContentTexts $texts,
        private readonly ContentTypeRegistry $types,
    ) {}

    /**
     * Whether contents of this type and tenant have translated languages at all.
     */
    public function isTranslated(Content $content): bool
    {
        return $this->types->forType((string) $content->type) !== null
            && $this->types->languageSource((string) $content->type)->translatedCodesFor((int) $content->tenant_id) !== [];
    }

    /**
     * The translated languages a content is needed in; none for a type nobody
     * registers or while no translator is bound.
     *
     * @return list<string>
     */
    public function languagesOf(Content $content): array
    {
        if ($this->types->forType((string) $content->type) === null) {
            return [];
        }

        $languages = $this->types->languageSource((string) $content->type)->translatedCodesFor((int) $content->tenant_id);

        return $languages === [] ? [] : array_values(array_intersect($languages, app(ContentTranslator::class)->languagesFor($content, $languages)));
    }

    /**
     * The content as it reads in that language — null when the language is
     * written (or not offered), so the stored language maps answer it.
     *
     * @param  Model|null  $record  a content, or a record that extends one
     */
    public function reader(?Model $record, string $language): ?TranslatedContent
    {
        $content = $record instanceof Content ? $record : $record?->getAttribute('content');

        if (! $content instanceof Content || ! $content->exists) {
            return null;
        }

        $source = $this->types->languageSource((string) $content->type);
        $tenantId = (int) $content->tenant_id;

        if (! in_array($language, $source->translatedCodesFor($tenantId), true)) {
            return null;
        }

        // A list eager-loads the rows of its language; whatever is loaded is filtered again.
        $rows = $content->relationLoaded('translations') ? $content->translations : $content->translations()->where('language', $language)->get();

        return new TranslatedContent($language, $source->defaultFor($tenantId), $this->keyed($rows->where('language', $language)));
    }

    /**
     * The texts of the content that still need a translation into the language:
     * new ones, and those whose original changed.
     *
     * @return array<string, TranslatableText>
     */
    public function pending(Content $content, string $language): array
    {
        $rows = $this->rowsOf($content, $language);

        return array_filter($this->texts->of($content), fn(TranslatableText $text): bool => $rows->get($text->key())?->source_hash !== $text->hash());
    }

    public function isComplete(Content $content, ?array $languages = null): bool
    {
        foreach ($languages ?? $this->languagesOf($content) as $language) {
            if ($this->pending($content, $language) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Brings the translations of a content up to date: forgets texts that are
     * gone, adopts what somebody wrote in the language earlier and has the rest
     * translated. One language failing does not keep the others waiting.
     *
     * @param  list<string>|null  $languages  null = every language the content is needed in
     *
     * @throws TranslationUnavailableException
     */
    public function sync(Content $content, ?array $languages = null): void
    {
        $languages ??= $this->languagesOf($content);

        if ($languages === []) {
            return;
        }

        // A message being sent and the job of its saved rows never pay twice.
        Cache::lock('content-translations:' . $content->getKey(), self::LOCK_SECONDS)->block(self::LOCK_WAIT_SECONDS, function () use ($content, $languages): void {
            $this->forgetGone($content);
            $failure = null;

            foreach ($languages as $language) {
                try {
                    $this->translate($content, $language);
                } catch (TranslationUnavailableException $exception) {
                    $this->rememberFailure($content, $exception->getMessage());

                    throw $exception;
                } catch (Throwable $exception) {
                    $failure ??= $exception;
                }
            }

            if ($failure !== null) {
                $this->rememberFailure($content, 'The translation failed. It is tried again automatically.');

                throw $failure;
            }

            $this->rememberFailure($content, $this->isComplete($content, $languages) ? null : 'Some texts could not be translated. They are tried again automatically.');
        });
    }

    /**
     * Why the last attempt left texts untranslated (a translation key), null
     * while nothing went wrong or a new attempt is on its way.
     */
    public function lastFailure(Content $content): ?string
    {
        return Cache::get(self::failureKey($content));
    }

    /**
     * A correction by hand. It counts until the original changes. False when
     * the content holds no such text.
     */
    public function correct(Content $content, string $language, string $key, string $text): bool
    {
        $original = $this->texts->of($content)[$key] ?? null;

        if ($original === null) {
            return false;
        }

        $this->store($content, $language, $original, $text, manual: true);

        return true;
    }

    /**
     * Has everything in the language translated again, corrections by hand
     * included: the stored texts stay readable here, but count as outdated
     * until the job was there.
     */
    public function translateAgain(Content $content, string $language): void
    {
        $content->translations()->where('language', $language)->update(['source_hash' => '']);
        $this->rememberFailure($content, null);

        TranslateContent::dispatch((int) $content->getKey())->afterCommit();
    }

    /**
     * The translatable texts of a content, by key.
     *
     * @return array<string, TranslatableText>
     */
    public function texts(Content $content): array
    {
        return $this->texts->of($content);
    }

    /**
     * The stored translations of a content in a language, by text key.
     *
     * @return Collection<string, ContentTranslation>
     */
    public function rowsOf(Content $content, string $language): Collection
    {
        return $this->keyed($content->translations()->where('language', $language)->get());
    }

    /**
     * Queues every content of the tenant (of all) that is not up to date.
     * Returns how many.
     */
    public function queueOutdated(?int $tenantId = null, ?string $language = null, bool $fresh = false): int
    {
        $count = 0;

        Content::query()->acrossTenants()
            ->whereIn('type', array_keys($this->types->types()))
            ->when($tenantId !== null, fn($query) => $query->where('tenant_id', $tenantId))
            ->chunkById(100, function (Collection $contents) use ($language, $fresh, &$count): void {
                foreach ($contents as $content) {
                    $languages = $this->languagesOf($content);
                    $languages = $language === null ? $languages : array_values(array_intersect($languages, [$language]));

                    if ($fresh) {
                        array_walk($languages, fn(string $code) => $this->translateAgain($content, $code));
                    } elseif ($languages !== [] && ! $this->isComplete($content, $languages)) {
                        TranslateContent::dispatch((int) $content->getKey());
                    } else {
                        continue;
                    }

                    $count += $languages === [] ? 0 : 1;
                }
            });

        return $count;
    }

    /**
     * The content a saved row belongs to — null for a record without one.
     */
    public function contentOf(Model $record): ?Content
    {
        for ($depth = 0; $record instanceof ContentCollectionRow && $depth < 6; $depth++) {
            $collection = $record->collection()->withoutGlobalScopes()->first();
            $record = match ($collection?->owner_type) {
                TranslatableText::ELEMENT => ContentElement::query()->find($collection->owner_id),
                TranslatableText::ROW => ContentCollectionRow::query()->acrossTenants()->find($collection->owner_id),
                default => null,
            };
        }

        return match (true) {
            $record instanceof Content => $record,
            $record instanceof ContentElement => Content::query()->acrossTenants()->find($record->content_id),
            default => null,
        };
    }

    private static function failureKey(Content $content): string
    {
        return 'content-translations-failure:' . $content->getKey();
    }

    private function translate(Content $content, string $language): void
    {
        $rows = $this->rowsOf($content, $language);
        $pending = $this->pending($content, $language);

        foreach ($pending as $key => $text) {
            $written = ! $rows->has($key) ? $text->writtenIn($language) : null;

            if ($written !== null) {
                $this->store($content, $language, $text, $written, manual: true);
                unset($pending[$key]);
            } elseif (! $text->needsTranslator()) {
                $this->store($content, $language, $text, $text->source);
                unset($pending[$key]);
            }
        }

        if ($pending === []) {
            return;
        }

        $from = $this->types->languageSource((string) $content->type)->defaultFor((int) $content->tenant_id);
        $translated = app(ContentTranslator::class)->translate($content, $from, $language, $pending);

        DB::transaction(function () use ($content, $language, $pending, $translated): void {
            foreach (array_intersect_key($translated, $pending) as $key => $text) {
                $this->store($content, $language, $pending[$key], $text);
            }
        });
    }

    private function store(Content $content, string $language, TranslatableText $original, string $text, bool $manual = false): void
    {
        ContentTranslation::query()->updateOrCreate(
            ['owner_type' => $original->ownerType, 'owner_id' => $original->ownerId, 'field' => $original->field, 'language' => $language],
            [
                'content_id' => $content->getKey(),
                'source_hash' => $original->hash(),
                'text' => $original->isRichText() ? HtmlSanitizer::sanitize($text) : $text,
                'is_manual' => $manual,
            ],
        );
    }

    private function rememberFailure(Content $content, ?string $reason): void
    {
        $reason === null
            ? Cache::forget(self::failureKey($content))
            : Cache::put(self::failureKey($content), $reason, now()->addDays(self::FAILURE_DAYS));
    }

    /**
     * Translations of elements and entries the content no longer holds.
     */
    private function forgetGone(Content $content): void
    {
        $texts = $this->texts->of($content);
        $gone = $content->translations()->get(['id', 'owner_type', 'owner_id', 'field'])
            ->reject(fn(ContentTranslation $row): bool => isset($texts[TranslatableText::keyOf($row->owner_type, (int) $row->owner_id, $row->field)]));

        if ($gone->isNotEmpty()) {
            ContentTranslation::query()->whereKey($gone->modelKeys())->delete();
        }
    }

    /**
     * @param  Collection<int, ContentTranslation>  $rows
     * @return Collection<string, ContentTranslation>
     */
    private function keyed(Collection $rows): Collection
    {
        return $rows->toBase()->keyBy(fn(ContentTranslation $row): string => TranslatableText::keyOf($row->owner_type, (int) $row->owner_id, $row->field));
    }
}
