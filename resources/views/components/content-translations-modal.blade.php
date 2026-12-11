<?php

use Livewire\Attributes\Locked;
use Livewire\Component;
use Noerd\Content\Models\Content;
use Noerd\Content\Models\ContentTranslation;
use Noerd\Content\Services\ContentTranslations;
use Noerd\Content\Support\ContentTypeRegistry;
use Noerd\Content\Support\LanguageMap;
use Noerd\Helpers\AccessHelper;
use Noerd\Support\HtmlSanitizer;

/*
 | The translations of one record's content, next to the original: shown to
 | whoever may read the record, corrected by whoever may write it. Opened from
 | the detail's YAML with the content type and the record:
 |
 |     modalComponent: content::content-translations-modal
 |     arguments:
 |       contentType: uki.article
 |       recordId: $modelId
 |
 | The record is resolved through its type's model within the tenant scope,
 | and only its OWN content is ever read or written.
 */
new class extends Component {
    #[Locked]
    public string $contentType = '';

    #[Locked]
    public int $recordId = 0;

    #[Locked]
    public ?string $language = null;

    /**
     * The translations as edited, by position of the text — the form never
     * names a text itself.
     *
     * @var array<int, string>
     */
    public array $texts = [];

    /**
     * What each position shows: the text's key, its original at the time of
     * loading and the translation it started with.
     *
     * @var array<int, array{key: string, hash: string, text: string}>
     */
    #[Locked]
    public array $loaded = [];

    public bool $saved = false;

    private ?Content $resolvedContent = null;

    public function mount(string $contentType, int|string $recordId): void
    {
        $this->contentType = $contentType;
        $this->recordId = (int) $recordId;

        abort_unless($this->content() !== null, 404);

        $this->language = $this->languageCodes()[0] ?? null;
        $this->load();
    }

    public function hydrate(): void
    {
        abort_unless($this->content() !== null, 404);
    }

    public function selectLanguage(string $language): void
    {
        if (in_array($language, $this->languageCodes(), true)) {
            $this->language = $language;
            $this->saved = false;
            $this->load();
        }
    }

    /**
     * Every text that was changed becomes a correction by hand.
     */
    public function save(ContentTranslations $translations): void
    {
        abort_unless($this->mayWrite(), 403);

        if ($this->language === null) {
            return;
        }

        $originals = $translations->texts($this->content());

        foreach ($this->loaded as $position => $shown) {
            $text = $this->texts[$position] ?? '';
            $original = $originals[$shown['key']] ?? null;

            if (! is_string($text) || $text === $shown['text'] || ! LanguageMap::hasText($text)) {
                continue;
            }

            // Somebody changed the original meanwhile: the correction belongs to another text.
            if ($original === null || $original->hash() !== $shown['hash']) {
                $this->addError('texts.' . $position, __('The original has changed. Please check the translation again.'));

                continue;
            }

            $translations->correct($this->content(), $this->language, $shown['key'], $text);
        }

        $this->saved = $this->getErrorBag()->isEmpty();
        $this->load();
    }

    /**
     * Has the shown language translated again, corrections by hand included.
     */
    public function translateAgain(): void
    {
        abort_unless($this->mayWrite(), 403);

        if ($this->language === null) {
            return;
        }

        $this->saved = false;
        app(ContentTranslations::class)->translateAgain($this->content(), $this->language);
        $this->refreshTranslations();
    }

    /**
     * Polled while a translation is on its way — never over somebody's typing.
     */
    public function refreshTranslations(): void
    {
        if ($this->texts === array_column($this->loaded, 'text')) {
            $this->load();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(ContentTranslations $translations, ContentTypeRegistry $types): array
    {
        $source = $types->languageSource($this->contentType);
        $names = $source->list()->names();
        $originals = $translations->texts($this->content());
        $rows = $this->language === null ? collect() : $translations->rowsOf($this->content(), $this->language);
        $items = [];

        foreach ($this->loaded as $position => $shown) {
            $original = $originals[$shown['key']] ?? null;

            if ($original !== null) {
                $row = $rows->get($shown['key']);
                $items[$position] = [
                    'text' => $original,
                    'originalHtml' => $original->isRichText() ? HtmlSanitizer::sanitize($original->source) : null,
                    'state' => $this->stateOf($row, $original->hash()),
                ];
            }
        }

        $isOutdated = collect($items)->contains(fn(array $item): bool => in_array($item['state'], ['missing', 'outdated'], true));

        return [
            'languages' => array_intersect_key($names, array_flip($this->languageCodes())),
            'originalLanguage' => $names[$source->defaultFor((int) $this->content()->tenant_id)] ?? '',
            'items' => $items,
            'mayWrite' => $this->mayWrite(),
            'isOutdated' => $isOutdated,
            'failure' => $isOutdated ? $translations->lastFailure($this->content()) : null,
        ];
    }

    private function stateOf(?ContentTranslation $row, string $hash): string
    {
        return match (true) {
            $row === null => 'missing',
            $row->source_hash !== $hash => 'outdated',
            $row->is_manual => 'manual',
            default => 'automatic',
        };
    }

    private function load(): void
    {
        $translations = app(ContentTranslations::class);
        $rows = $this->language === null ? collect() : $translations->rowsOf($this->content(), $this->language);

        $this->loaded = [];

        foreach ($this->language === null ? [] : $translations->texts($this->content()) as $key => $original) {
            $this->loaded[] = ['key' => $key, 'hash' => $original->hash(), 'text' => (string) ($rows->get($key)?->text ?? '')];
        }

        $this->texts = array_column($this->loaded, 'text');
    }

    /**
     * @return list<string>
     */
    private function languageCodes(): array
    {
        return app(ContentTypeRegistry::class)->languageSource($this->contentType)->translatedCodesFor((int) $this->content()->tenant_id);
    }

    private function mayWrite(): bool
    {
        $type = app(ContentTypeRegistry::class)->forType($this->contentType);

        return $type !== null && AccessHelper::canWriteObject($type->modelClass);
    }

    private function content(): ?Content
    {
        if ($this->resolvedContent !== null) {
            return $this->resolvedContent;
        }

        $type = app(ContentTypeRegistry::class)->forType($this->contentType);

        if ($type === null || ! method_exists($type->modelClass, 'ownContent') || ! AccessHelper::canReadObject($type->modelClass)) {
            return null;
        }

        return $this->resolvedContent = $type->modelClass::query()->find($this->recordId)?->ownContent();
    }
}; ?>

@php
    $badges = [
        'missing' => ['warning', $failure === null ? __('Being translated') : __('Not translated')],
        'outdated' => ['warning', $failure === null ? __('Being translated') : __('Not translated')],
        'manual' => ['primary', __('Corrected by hand')],
        'automatic' => ['success', __('Translated automatically')],
    ];
@endphp

<x-noerd::page>
    <x-slot:header>
        <x-noerd::modal-title>{{ __('Translations') }}</x-noerd::modal-title>
    </x-slot:header>

    <x-noerd::tab-content :layout="[]" :modelId="$recordId" :showBlock="false">
        <x-slot:tab1>
            <div class="space-y-6" @if ($isOutdated && $failure === null) wire:poll.5s="refreshTranslations" @endif>
                @if ($languages === [])
                    <p class="text-sm text-zinc-600">{{ __('No content language is translated automatically. Switch it on in Setup → Content Languages.') }}</p>
                @else
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Language') }}">
                        @foreach ($languages as $code => $name)
                            <x-noerd::button
                                type="button"
                                wire:key="language-{{ $code }}"
                                :variant="$language === $code ? 'primary' : 'secondary'"
                                :aria-pressed="$language === $code ? 'true' : 'false'"
                                wire:click="selectLanguage({{ \Illuminate\Support\Js::from($code) }})"
                            >{{ $name }}</x-noerd::button>
                        @endforeach
                    </div>

                    <p class="text-sm text-zinc-600">
                        {{ __('A text is translated after it was saved. Until then its readers see the original. A correction by hand stays until the original changes.') }}
                    </p>

                    @if ($failure !== null)
                        <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">
                            {{ __($failure) }} {{ __('Until then its readers see the original.') }}
                        </p>
                    @endif

                    @forelse ($items as $position => $item)
                        <section wire:key="text-{{ $language }}-{{ $item['text']->key() }}" class="border-t border-zinc-200 pt-4">
                            <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                                <span class="font-medium text-zinc-900">{{ __($item['text']->label) }}</span>
                                @if ($item['text']->group !== '')
                                    <span class="text-zinc-500">{{ __($item['text']->group) }}</span>
                                @endif
                                <x-noerd::badge :variant="$badges[$item['state']][0]">{{ $badges[$item['state']][1] }}</x-noerd::badge>
                            </div>
                            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                <div>
                                    <div class="mb-1 text-xs text-zinc-500">{{ $originalLanguage }}</div>
                                    @if ($item['originalHtml'] !== null)
                                        <x-noerd::rich-text :content="$item['originalHtml']" class="text-sm text-zinc-700" />
                                    @else
                                        <div class="text-sm whitespace-pre-line text-zinc-700">{{ $item['text']->source }}</div>
                                    @endif
                                </div>
                                <div wire:key="edit-{{ $language }}-{{ $position }}-{{ md5($loaded[$position]['text']) }}">
                                    <div class="mb-1 text-xs text-zinc-500">{{ $languages[$language] ?? $language }}</div>
                                    @if ($item['originalHtml'] !== null)
                                        <x-noerd::forms.tiptap field="texts.{{ $position }}" :content="$loaded[$position]['text']" :readonly="! $mayWrite" />
                                    @else
                                        <textarea
                                            wire:model="texts.{{ $position }}"
                                            rows="{{ $item['text']->type === 'translatableTextarea' ? 6 : 2 }}"
                                            aria-label="{{ __($item['text']->label) }}"
                                            lang="{{ $language }}"
                                            @readonly(! $mayWrite)
                                            class="focus:ring-brand-border block w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-base text-zinc-700 shadow-xs focus:ring-2 focus:ring-offset-2 focus:outline-none sm:text-sm"
                                        ></textarea>
                                    @endif
                                    <x-noerd::input-error :messages="$errors->get('texts.' . $position)" class="mt-2" />
                                </div>
                            </div>
                        </section>
                    @empty
                        <p class="text-sm text-zinc-600">{{ __('There is no text to translate yet.') }}</p>
                    @endforelse
                @endif
            </div>
        </x-slot:tab1>
    </x-noerd::tab-content>

    <x-slot:footer>
        <div class="flex w-full flex-wrap items-center gap-2">
            @if ($mayWrite && $items !== [])
                <x-noerd::button
                    variant="secondary"
                    type="button"
                    icon="arrow-path"
                    wire:click="translateAgain"
                    wire:confirm="{{ __('Translate everything in this language again? Corrections by hand are replaced.') }}"
                >{{ __('Translate again') }}</x-noerd::button>
            @endif

            <div class="ml-auto flex items-center gap-2">
                @if ($saved)
                    <span class="text-sm text-green-700" role="status">{{ __('Saved') }}</span>
                @endif
                <x-noerd::button variant="secondary" type="button" wire:click="$dispatch('closeTopModal')">{{ __('Close') }}</x-noerd::button>
                @if ($mayWrite && $items !== [])
                    <x-noerd::button variant="primary" type="button" wire:click="save">{{ __('Save') }}</x-noerd::button>
                @endif
            </div>
        </div>
    </x-slot:footer>
</x-noerd::page>
