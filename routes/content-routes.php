<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 | The content languages are a tenant-wide setting of every module that writes
 | contents — not of the CMS app: they live in the setup next to the admin
 | panel's languages and are admin-only (setup middleware + ComponentAccessGuard).
 */
Route::prefix('setup')
    ->middleware(['noerd', 'setup'])
    ->group(function (): void {
        Route::livewire('content-languages', 'content::content-languages-list')->name('content.languages');
        Route::livewire('content-language/{modelId}', 'content::content-language-detail')->name('content.language.detail');
    });
