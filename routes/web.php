<?php

use App\Http\Controllers\App\Fiscal\CiotController;
use App\Http\Controllers\App\Fiscal\FiscalUtilityController;
use App\Http\Controllers\MicrosoftGraphAuthorizationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/admin');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/microsoft/graph/connect', [MicrosoftGraphAuthorizationController::class, 'connect']);
    Route::get('/microsoft/graph/callback', [MicrosoftGraphAuthorizationController::class, 'callback']);

    Route::prefix('app')->name('app.')->group(function (): void {
        Route::prefix('api')->name('api.')->group(function (): void {
            Route::get('/antt-freight/bootstrap', [FiscalUtilityController::class, 'anttBootstrap'])->name('antt.bootstrap');
            Route::post('/antt-freight/calculate', [FiscalUtilityController::class, 'calculateAnttFreight'])->name('antt.calculate');
            Route::get('/cities/search', [FiscalUtilityController::class, 'searchCities'])->name('cities.search');
            Route::post('/cities/distance', [FiscalUtilityController::class, 'calculateDistance'])->name('cities.distance');
            Route::get('/cep/{cep}', [FiscalUtilityController::class, 'lookupCep'])->name('cep.lookup');
            Route::post('/companies/inline', [FiscalUtilityController::class, 'storeInlineCompany'])->name('companies.inline');
        });

        Route::prefix('emissoes')->name('fiscal.')->group(function (): void {
            Route::get('/ciot', [CiotController::class, 'index'])->name('ciot.index');
            Route::get('/ciot/novo', [CiotController::class, 'create'])->name('ciot.create');
            Route::post('/ciot', [CiotController::class, 'store'])->name('ciot.store');
            Route::get('/ciot/{ciot}', [CiotController::class, 'show'])->name('ciot.show');
            Route::get('/ciot/{ciot}/editar', [CiotController::class, 'edit'])->name('ciot.edit');
            Route::put('/ciot/{ciot}', [CiotController::class, 'update'])->name('ciot.update');
            Route::post('/ciot/{ciot}/emitir', [CiotController::class, 'emit'])->name('ciot.emit');
            Route::post('/ciot/{ciot}/encerrar', [CiotController::class, 'close'])->name('ciot.close');
            Route::post('/ciot/{ciot}/cancelar', [CiotController::class, 'cancel'])->name('ciot.cancel');
            Route::delete('/ciot/{ciot}', [CiotController::class, 'destroy'])->name('ciot.destroy');
        });
    });
});
