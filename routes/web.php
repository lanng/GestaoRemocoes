<?php

use App\Http\Controllers\App\Auth\AuthenticatedSessionController;
use App\Http\Controllers\App\Catalog\CompanyController;
use App\Http\Controllers\App\Catalog\DriverController;
use App\Http\Controllers\App\Catalog\VehicleController;
use App\Http\Controllers\App\Financial\IntegrationInboxController;
use App\Http\Controllers\App\Financial\PaymentBatchController;
use App\Http\Controllers\App\Fiscal\CiotController;
use App\Http\Controllers\App\Fiscal\CteBatchController;
use App\Http\Controllers\App\Fiscal\CteController;
use App\Http\Controllers\App\Fiscal\FiscalUtilityController;
use App\Http\Controllers\App\Fiscal\MdfeController;
use App\Http\Controllers\App\Operations\RegisterController;
use App\Http\Controllers\App\System\ActivityLogController;
use App\Http\Controllers\App\System\MicrosoftGraphSettingsController;
use App\Http\Controllers\MicrosoftGraphAuthorizationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/app');
});

Route::middleware('guest')->prefix('app')->name('app.')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/microsoft/graph/connect', [MicrosoftGraphAuthorizationController::class, 'connect']);
    Route::get('/microsoft/graph/callback', [MicrosoftGraphAuthorizationController::class, 'callback']);

    Route::prefix('app')->name('app.')->group(function (): void {
        Route::get('/', fn () => redirect()->route('app.operations.registers.index'))->name('home');

        Route::prefix('api')->name('api.')->group(function (): void {
            Route::get('/antt-freight/bootstrap', [FiscalUtilityController::class, 'anttBootstrap'])->name('antt.bootstrap');
            Route::post('/antt-freight/calculate', [FiscalUtilityController::class, 'calculateAnttFreight'])->name('antt.calculate');
            Route::get('/cities/search', [FiscalUtilityController::class, 'searchCities'])->name('cities.search');
            Route::post('/cities/distance', [FiscalUtilityController::class, 'calculateDistance'])->name('cities.distance');
            Route::get('/cep/{cep}', [FiscalUtilityController::class, 'lookupCep'])->name('cep.lookup');
            Route::post('/companies/inline', [FiscalUtilityController::class, 'storeInlineCompany'])->name('companies.inline');
        });

        Route::prefix('emissoes')->name('fiscal.')->group(function (): void {
            Route::get('/lotes-cte', [CteBatchController::class, 'index'])->name('batches.index');
            Route::get('/lotes-cte/{cteEmissionBatch}', [CteBatchController::class, 'show'])->name('batches.show');
            Route::post('/lotes-cte/{cteEmissionBatch}/aprovar', [CteBatchController::class, 'approve'])->name('batches.approve');
            Route::get('/lotes-cte/{cteEmissionBatch}/registros-elegiveis', [CteBatchController::class, 'searchEligibleRegisters'])->name('batches.eligible-registers');
            Route::post('/lotes-cte/{cteEmissionBatch}/registros', [CteBatchController::class, 'addRegisters'])->name('batches.add-registers');
            Route::post('/lotes-cte/{cteEmissionBatch}/documentos/{cteDocument}/conciliar-parte', [CteBatchController::class, 'resolveParty'])->name('batches.resolve-party');
            Route::delete('/lotes-cte/{cteEmissionBatch}/documentos/{cteDocument}', [CteBatchController::class, 'removeDocument'])->name('batches.remove-document');
            Route::delete('/lotes-cte/{cteEmissionBatch}', [CteBatchController::class, 'destroy'])->name('batches.destroy');

            Route::get('/cte', [CteController::class, 'index'])->name('cte.index');
            Route::get('/cte/novo-avulso', [CteController::class, 'createAvulso'])->name('cte.create-avulso');
            Route::post('/cte/avulso', [CteController::class, 'storeAvulso'])->name('cte.store-avulso');
            Route::get('/cte/novo-alcool', [CteController::class, 'createAlcohol'])->name('cte.create-alcohol');
            Route::post('/cte/alcool/preview', [CteController::class, 'previewAlcoholXmls'])->name('cte.preview-alcohol');
            Route::post('/cte/alcool', [CteController::class, 'storeAlcohol'])->name('cte.store-alcohol');
            Route::post('/cte/xmls-periodo', [CteController::class, 'downloadXmlsByPeriod'])->name('cte.download-xmls');
            Route::get('/cte/{cteDocument}', [CteController::class, 'show'])->name('cte.show');
            Route::post('/cte/{cteDocument}/enfileirar', [CteController::class, 'queue'])->name('cte.queue');
            Route::put('/cte/{cteDocument}/rascunho', [CteController::class, 'updateDraft'])->name('cte.update-draft');
            Route::delete('/cte/{cteDocument}', [CteController::class, 'destroy'])->name('cte.destroy');
            Route::post('/cte/{cteDocument}/consultar-sefaz', [CteController::class, 'consultSefaz'])->name('cte.consult-sefaz');
            Route::put('/cte/{cteDocument}/rejeitado', [CteController::class, 'updateRejected'])->name('cte.update-rejected');
            Route::post('/cte/{cteDocument}/reenviar', [CteController::class, 'retryRejected'])->name('cte.retry-rejected');
            Route::post('/cte/{cteDocument}/substituir', [CteController::class, 'supersedeRejected'])->name('cte.supersede');
            Route::post('/cte/{cteDocument}/cancelar', [CteController::class, 'cancel'])->name('cte.cancel');
            Route::get('/cte/{cteDocument}/xml', [CteController::class, 'downloadXml'])->name('cte.xml');
            Route::get('/cte/{cteDocument}/dacte', [CteController::class, 'downloadDacte'])->name('cte.dacte');

            Route::get('/mdfe', [MdfeController::class, 'index'])->name('mdfe.index');
            Route::get('/mdfe/novo', [MdfeController::class, 'create'])->name('mdfe.create');
            Route::post('/mdfe/prefill-ciot', [MdfeController::class, 'prefillNewCiot'])->name('mdfe.prefill-ciot');
            Route::post('/mdfe', [MdfeController::class, 'store'])->name('mdfe.store');
            Route::post('/mdfe/xmls-periodo', [MdfeController::class, 'downloadXmlsByPeriod'])->name('mdfe.download-xmls');
            Route::get('/mdfe/{mdfeDocument}', [MdfeController::class, 'show'])->name('mdfe.show');
            Route::get('/mdfe/{mdfeDocument}/editar', [MdfeController::class, 'edit'])->name('mdfe.edit');
            Route::put('/mdfe/{mdfeDocument}', [MdfeController::class, 'update'])->name('mdfe.update');
            Route::post('/mdfe/{mdfeDocument}/encerrar', [MdfeController::class, 'close'])->name('mdfe.close');
            Route::post('/mdfe/{mdfeDocument}/retomar-ciot', [MdfeController::class, 'resumeCiotClosure'])->name('mdfe.resume-ciot');
            Route::post('/mdfe/{mdfeDocument}/cancelar', [MdfeController::class, 'cancel'])->name('mdfe.cancel');
            Route::post('/mdfe/{mdfeDocument}/reenviar', [MdfeController::class, 'retry'])->name('mdfe.retry');
            Route::post('/mdfe/{mdfeDocument}/conciliar', [MdfeController::class, 'reconcile'])->name('mdfe.reconcile');
            Route::delete('/mdfe/{mdfeDocument}', [MdfeController::class, 'destroy'])->name('mdfe.destroy');
            Route::get('/mdfe/{mdfeDocument}/xml', [MdfeController::class, 'downloadXml'])->name('mdfe.xml');
            Route::get('/mdfe/{mdfeDocument}/damdfe', [MdfeController::class, 'downloadDamdfe'])->name('mdfe.damdfe');
            Route::get('/mdfe/{mdfeDocument}/eventos/{event}/xml', [MdfeController::class, 'downloadEventXml'])->name('mdfe.event-xml');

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

        Route::prefix('cadastros')->name('catalog.')->group(function (): void {
            Route::get('/empresas', [CompanyController::class, 'index'])->name('companies.index');
            Route::get('/empresas/nova', [CompanyController::class, 'create'])->name('companies.create');
            Route::post('/empresas', [CompanyController::class, 'store'])->name('companies.store');
            Route::get('/empresas/{company}/editar', [CompanyController::class, 'edit'])->name('companies.edit');
            Route::put('/empresas/{company}', [CompanyController::class, 'update'])->name('companies.update');

            Route::get('/frota', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::get('/frota/novo', [VehicleController::class, 'create'])->name('vehicles.create');
            Route::post('/frota', [VehicleController::class, 'store'])->name('vehicles.store');
            Route::get('/frota/{ciotVehicle}/editar', [VehicleController::class, 'edit'])->name('vehicles.edit');
            Route::put('/frota/{ciotVehicle}', [VehicleController::class, 'update'])->name('vehicles.update');

            Route::get('/motoristas', [DriverController::class, 'index'])->name('drivers.index');
            Route::get('/motoristas/novo', [DriverController::class, 'create'])->name('drivers.create');
            Route::post('/motoristas', [DriverController::class, 'store'])->name('drivers.store');
            Route::get('/motoristas/{mdfeDriver}/editar', [DriverController::class, 'edit'])->name('drivers.edit');
            Route::put('/motoristas/{mdfeDriver}', [DriverController::class, 'update'])->name('drivers.update');
            Route::delete('/motoristas/{mdfeDriver}', [DriverController::class, 'destroy'])->name('drivers.destroy');
        });

        Route::prefix('operacional')->name('operations.')->group(function (): void {
            Route::get('/registros', [RegisterController::class, 'index'])->name('registers.index');
            Route::get('/registros/novo', [RegisterController::class, 'create'])->name('registers.create');
            Route::post('/registros', [RegisterController::class, 'store'])->name('registers.store');
            Route::post('/registros/extrair-pdf', [RegisterController::class, 'extractPdf'])->name('registers.extract-pdf');
            Route::post('/registros/extrair-whatsapp', [RegisterController::class, 'extractWhatsapp'])->name('registers.extract-whatsapp');
            Route::post('/registros/lote-cte', [RegisterController::class, 'createCteBatch'])->name('registers.create-cte-batch');
            Route::post('/registros/situacao-em-massa', [RegisterController::class, 'bulkUpdateStatus'])->name('registers.bulk-status');
            Route::post('/registros/exportar-excel', [RegisterController::class, 'exportExcel'])->name('registers.export-excel');
            Route::post('/registros/exportar-json', [RegisterController::class, 'exportJson'])->name('registers.export-json');
            Route::delete('/registros/excluir-em-massa', [RegisterController::class, 'bulkDestroy'])->name('registers.bulk-destroy');
            Route::get('/registros/{register}', [RegisterController::class, 'show'])->name('registers.show');
            Route::get('/registros/{register}/editar', [RegisterController::class, 'edit'])->name('registers.edit');
            Route::put('/registros/{register}', [RegisterController::class, 'update'])->name('registers.update');
            Route::delete('/registros/{register}', [RegisterController::class, 'destroy'])->name('registers.destroy');
            Route::patch('/registros/{register}/condicao', [RegisterController::class, 'updateCondition'])->name('registers.condition');
            Route::patch('/registros/{register}/cor', [RegisterController::class, 'updateCellColor'])->name('registers.color');
            Route::post('/registros/{register}/situacao', [RegisterController::class, 'updateStatus'])->name('registers.status');
            Route::post('/registros/{register}/ciencia-integracao', [RegisterController::class, 'acknowledgeIntegration'])->name('registers.ack-integration');
        });

        Route::prefix('financeiro')->name('financial.')->group(function (): void {
            Route::get('/pagamentos', [PaymentBatchController::class, 'index'])->name('payment-batches.index');
            Route::post('/pagamentos/gerar-pendentes', [PaymentBatchController::class, 'generatePending'])->name('payment-batches.generate');
            Route::get('/pagamentos/{paymentBatch}', [PaymentBatchController::class, 'show'])->name('payment-batches.show');
            Route::get('/pagamentos/{paymentBatch}/registros-elegiveis', [PaymentBatchController::class, 'searchEligibleRegisters'])->name('payment-batches.eligible-registers');
            Route::post('/pagamentos/{paymentBatch}/itens', [PaymentBatchController::class, 'addItems'])->name('payment-batches.add-items');
            Route::post('/pagamentos/{paymentBatch}/confirmar', [PaymentBatchController::class, 'confirm'])->name('payment-batches.confirm');
            Route::delete('/pagamentos/{paymentBatch}/itens/{item}', [PaymentBatchController::class, 'removeItem'])->name('payment-batches.remove-item');

            Route::get('/integracoes', [IntegrationInboxController::class, 'index'])->name('integration-inbox.index');
            Route::get('/integracoes/{integrationInboxItem}', [IntegrationInboxController::class, 'show'])->name('integration-inbox.show');
            Route::get('/integracoes/{integrationInboxItem}/registros', [IntegrationInboxController::class, 'searchRegisters'])->name('integration-inbox.registers');
            Route::post('/integracoes/{integrationInboxItem}/conciliar-checklist', [IntegrationInboxController::class, 'conciliateChecklist'])->name('integration-inbox.conciliate');
            Route::post('/integracoes/{integrationInboxItem}/descartar-checklist', [IntegrationInboxController::class, 'dismissChecklist'])->name('integration-inbox.dismiss-checklist');
            Route::post('/integracoes/{integrationInboxItem}/revisar-cte', [IntegrationInboxController::class, 'reviewCteError'])->name('integration-inbox.review-cte');
            Route::post('/integracoes/{integrationInboxItem}/importar-remocao', [IntegrationInboxController::class, 'completeRemoval'])->name('integration-inbox.complete-removal');
            Route::post('/integracoes/{integrationInboxItem}/aceitar-remocao', [IntegrationInboxController::class, 'acceptRemoval'])->name('integration-inbox.accept-removal');
            Route::post('/integracoes/{integrationInboxItem}/tentar-novamente', [IntegrationInboxController::class, 'retryRemoval'])->name('integration-inbox.retry-removal');
            Route::post('/integracoes/{integrationInboxItem}/rejeitar-remocao', [IntegrationInboxController::class, 'rejectRemoval'])->name('integration-inbox.reject-removal');
            Route::post('/integracoes/{integrationInboxItem}/reconhecer', [IntegrationInboxController::class, 'acknowledgeRemoval'])->name('integration-inbox.acknowledge-removal');
        });

        Route::prefix('sistema')->name('system.')->group(function (): void {
            Route::get('/auditoria', [ActivityLogController::class, 'index'])->name('activity-logs.index');
            Route::get('/auditoria/{activity}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
            Route::get('/outlook', [MicrosoftGraphSettingsController::class, 'index'])->name('microsoft-graph.index');
        });

        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    });
});
