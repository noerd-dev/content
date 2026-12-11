<?php

use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Noerd\Content\Contracts\ContentTranslator;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Helpers\TenantHelper;
use Noerd\Models\SetupLanguage;
use Noerd\Traits\NoerdDetail;

new class extends Component {
    use NoerdDetail {
        store as protected storeLanguage;
    }

    public ?string $detailPrimary = 'contentLanguageId';

    public $detailModel = ContentLanguage::class;

    /** Whether an installed module translates contents. */
    #[Locked]
    public bool $offersTranslation = false;

    public function mount(): void
    {
        $this->initDetail();
        $this->offersTranslation = app()->bound(ContentTranslator::class);

        // The next free position — computed, so not a YAML default.
        if (! $this->modelId) {
            $this->detailData['sort_order'] = (int) ContentLanguage::max('sort_order') + 1;
            $this->detailData['is_translated'] = $this->offersTranslation;
        }
    }

    /**
     * The last language and the default language stay — the delete button is
     * hidden for them and delete() refuses.
     */
    #[Computed]
    public function canDeleteLanguage(): bool
    {
        if (! $this->modelId || ($this->detailData['is_default'] ?? false)) {
            return false;
        }

        return ContentLanguage::count() > 1;
    }

    /**
     * The code is stored as the key of every translated text and rendered into
     * markup — it is a language tag, nothing else, unique per tenant.
     */
    public function store(): void
    {
        if (is_string($this->detailData['code'] ?? null)) {
            $this->detailData['code'] = mb_trim($this->detailData['code']);
        }

        $this->validate(
            ['detailData.code' => [
                'required',
                'string',
                'regex:' . ContentLanguage::CODE_PATTERN,
                Rule::unique('content_languages', 'code')
                    ->where('tenant_id', TenantHelper::currentTenantId())
                    ->ignore($this->modelId),
            ]],
            [
                'detailData.code.regex' => __('The code must be a language code such as "de" or "en-GB".'),
                'detailData.code.unique' => __('A language with this code already exists.'),
            ],
        );

        $this->detailData['is_translated'] = $this->offersTranslation
            && ! ($this->detailData['is_default'] ?? false)
            && (bool) ($this->detailData['is_translated'] ?? false);

        // People write in the languages of the admin panel; a further one is
        // only for readers. A language that was written so far may stay one.
        if ($this->offersTranslation && ! $this->modelId && ! $this->detailData['is_translated'] && ! in_array($this->detailData['code'], SetupLanguage::activeCodes(), true)) {
            $this->addError('detailData.is_translated', __('The admin panel is not used in this language, so nobody writes in it. Please have it translated automatically.'));

            return;
        }

        $this->storeLanguage();
    }

    public function delete(): void
    {
        if (! $this->canDeleteLanguage) {
            return;
        }

        ContentLanguage::find($this->modelId)?->delete();
        $this->closeModalProcess($this->getListComponent());
    }
}; ?>

<x-noerd::page>
    <x-slot:header>
        <x-noerd::modal-title>{{ __('Content Language') }}</x-noerd::modal-title>
    </x-slot:header>

    <x-noerd::tab-content :layout="$pageLayout" :modelId="$modelId">
        <x-slot:tab1>
            @if($modelId && ($detailData['is_default'] ?? false))
                <x-noerd::info-box>
                    {{ __('This language is set as the default language and cannot be deleted.') }}
                </x-noerd::info-box>
            @endif
        </x-slot:tab1>
    </x-noerd::tab-content>

    <x-slot:footer>
        <x-noerd::delete-save-bar :showDelete="$this->canDeleteLanguage"/>
    </x-slot:footer>
</x-noerd::page>
