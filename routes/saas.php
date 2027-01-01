<?php

use App\Domains\Finance\UI\Controllers\BankCatalogController;
use App\Domains\Platform\UI\Controllers\AccountInspectionController;
use App\Domains\Platform\UI\Controllers\ClientController;
use App\Domains\Users\UI\Controllers\Settings\ProfilePhotoController;
use App\Domains\Users\UI\Controllers\UserController;
use App\Support\ApiPage;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [ClientController::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'can:access-saas', 'verified'])->group(function () {
    Route::prefix('saas/usuarios')->name('saas.users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])
            ->name('index')
            ->middleware('can:platform.users.list');

        Route::get('{userId}/foto/{version}', [ProfilePhotoController::class, 'showDirectory'])
            ->whereNumber('userId')
            ->whereUuid('version')
            ->name('photo')
            ->middleware('can:platform.users.view');

        Route::post('/', [UserController::class, 'store'])
            ->name('store')
            ->middleware('can:platform.users.create');
    });

    Route::prefix('saas/bancos')->name('saas.banks.')->group(function () {
        Route::get('/', [BankCatalogController::class, 'index'])->name('index')->middleware('can:platform.banks.list');
        Route::post('/', [BankCatalogController::class, 'sync'])->name('sync')->middleware('can:platform.banks.sync');
    });

    Route::prefix('saas/contas')->name('saas.accounts.')->scopeBindings()->group(function () {
        Route::get('/', [ClientController::class, 'index'])
            ->name('index')
            ->middleware('can:platform.accounts.list');

        Route::post('/', [ClientController::class, 'store'])
            ->name('store')
            ->middleware('can:platform.accounts.create');

        Route::get('{client}', [ClientController::class, 'show'])
            ->whereNumber('client')
            ->name('show')
            ->middleware('can:platform.accounts.view');

        Route::get('{client}/editar', [ClientController::class, 'edit'])
            ->name('edit')
            ->middleware('can:platform.accounts.update');

        Route::get('{client}/visualizar', [ClientController::class, 'preview'])
            ->name('preview')
            ->middleware('can:platform.accounts.view');

        Route::get('{client}/inspecao/usuarios', [AccountInspectionController::class, 'options'])
            ->name('inspection.options')
            ->middleware('can:platform.inspection.list');

        Route::get(
            '{client}/inspecao/usuarios/{userId}/foto/{version}',
            [ProfilePhotoController::class, 'showInspection'],
        )
            ->whereNumber('userId')
            ->whereUuid('version')
            ->name('inspection.photo')
            ->middleware('can:platform.inspection.list');

        Route::post('{client}/inspecao', [AccountInspectionController::class, 'start'])
            ->block()
            ->name('inspection.start')
            ->middleware('can:platform.inspection.start');

        Route::patch('{client}', [ClientController::class, 'update'])
            ->whereNumber('client')
            ->name('update')
            ->middleware('can:platform.accounts.update');
    });

    Route::redirect('saas/clientes/{client}', '/saas/contas/{client}');
    Route::get('{page}', fn () => ApiPage::respond())
        ->where('page', '[a-z0-9][a-z0-9_-]*\.html')
        ->name('saas.theme.preview');
});
