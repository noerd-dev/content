<?php

use Livewire\Attributes\Locked;
use Livewire\Component;
use Noerd\Content\Support\ContentLanguageSource;
use Noerd\Models\SetupLanguage;

/*
 | The language switch of a document written in the CONTENT languages (a
 | message, an intranet page) — the tenant's content languages, independent of
 | the admin panel's and the website's languages; one that is translated instead of
 | written is not offered. It sets the editing language
 | of the session (the translatable inputs of the form follow it) and tells the
 | hosting editor (`languageChanged`). Mounted with `source: 'cms'` it switches
 | between the languages of that source instead (an entry of a website
 | collection).
 */
new class extends Component {
    #[Locked]
    public string $source = 'content';

    public function setLanguage(string $code): void
    {
        // Only a language somebody writes in becomes the editing language.
        if (! in_array($code, $this->languageSource()->writingCodes(), true)) {
            return;
        }

        session([SetupLanguage::SESSION_KEY => $code]);
        $this->dispatch('languageChanged');
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $source = $this->languageSource();

        return [
            'languages' => array_intersect_key($source->list()->names(), array_flip($source->writingCodes())),
            'selected' => $source->selectedCode(),
        ];
    }

    private function languageSource(): ContentLanguageSource
    {
        return ContentLanguageSource::tryFrom($this->source) ?? ContentLanguageSource::Content;
    }
} ?>

<div>
    @if (count($languages) > 1)
        <div class="flex w-fit items-center gap-3 rounded-lg border border-gray-200 bg-white px-3 py-1" role="group" aria-label="{{ __('Content language') }}">
            @foreach ($languages as $code => $name)
                <button
                    type="button"
                    title="{{ $name }}"
                    @class([
                        'cursor-pointer text-sm',
                        'text-black underline' => $selected === $code,
                        'text-gray-500 hover:text-black' => $selected !== $code,
                    ])
                    @if ($selected === $code) aria-current="true" @endif
                    wire:click="setLanguage({{ \Illuminate\Support\Js::from($code) }})"
                >{{ mb_strtoupper($code) }}</button>
            @endforeach
        </div>
    @endif
</div>
