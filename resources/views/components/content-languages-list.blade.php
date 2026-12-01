<?php

use Livewire\Component;
use Noerd\Content\Models\ContentLanguage;
use Noerd\Traits\NoerdList;

new class extends Component {
    use NoerdList;

    public $listModel = ContentLanguage::class;

    public ?string $detailRoute = 'content.language.detail';

    public $detailComponent = 'content::content-language-detail';
} ?>

<x-noerd::page>
    <x-noerd::list />
</x-noerd::page>
