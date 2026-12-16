<?php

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
    });
});
