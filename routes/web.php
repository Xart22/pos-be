<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\BahanBakuController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BankImportController;
use App\Http\Controllers\CashbonController;
use App\Http\Controllers\CashDrawerController;
use App\Http\Controllers\CashInController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CashOutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OperationalController;
use App\Http\Controllers\PaymentSettlementController;
use App\Http\Controllers\PayrollPaymentController;
use App\Http\Controllers\PeriodClosingController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionReturnController;
use App\Http\Controllers\UsersController;
use App\Http\Controllers\VariantController;
use App\Http\Controllers\WasteController;
use App\Http\Controllers\WhatsAppController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/users', [UsersController::class, 'index'])
        ->name('users.index');

    Route::post('/users', [UsersController::class, 'store'])
        ->name('users.store');

    Route::put('/users/{id}', [UsersController::class, 'update'])
        ->name('users.update');

    Route::delete('/users/{id}', [UsersController::class, 'destroy'])
        ->name('users.destroy');

    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('transactions/detail/{id}', [TransactionController::class, 'getTransactionsById'])
        ->name('transactions.show');

    Route::post('transactions/{transaction}/void', [TransactionController::class, 'voidTransaction'])
        ->name('transactions.void');

    Route::get('transactions/{transaction}/return', [TransactionReturnController::class, 'create'])
        ->name('transactions.return.create');
    Route::post('transactions/{transaction}/return', [TransactionReturnController::class, 'store'])
        ->name('transactions.return.store');

    Route::get('transactions/{date?}', [TransactionController::class, 'getTransactions'])
        ->name('transactions.index');

    Route::put('cash-drawers/{cashDrawer}/correct', [CashDrawerController::class, 'correct'])
        ->name('cash-drawers.correct');

    Route::get('cashbon', [CashbonController::class, 'index'])
        ->name('cashbon.index');

    Route::post('cashbon/request', [CashbonController::class, 'store'])
        ->name('cashbon.request');

    Route::patch('cashbon/{cashbon}/status', [CashbonController::class, 'updateStatus'])
        ->name('cashbon.status');


    Route::get('/master-data/variants', [VariantController::class, 'index'])
        ->name('variants.index');

    Route::post('/master-data/variants', [VariantController::class, 'store'])
        ->name('variants.store');

    Route::put('/master-data/variants/{variant}', [VariantController::class, 'update'])
        ->name('variants.update');

    Route::delete('/master-data/variants/{variant}', [VariantController::class, 'destroy'])
        ->name('variants.destroy');

    Route::get('/master-data/categories', [CategoryController::class, 'index'])
        ->name('categories.index');

    Route::post('/master-data/categories', [CategoryController::class, 'store'])
        ->name('categories.store');

    Route::put('/master-data/categories/{category}', [CategoryController::class, 'update'])
        ->name('categories.update');

    Route::delete('/master-data/categories/{category}', [CategoryController::class, 'destroy'])
        ->name('categories.destroy');

    Route::get('master-data/menu', [MenuController::class, 'index'])
        ->name('menu.index');

    Route::post('master-data/menu', [MenuController::class, 'store'])
        ->name('menu.store');

    Route::put('master-data/menu/{id}', [MenuController::class, 'update'])
        ->name('menu.update');

    Route::delete('master-data/menu/{id}', [MenuController::class, 'destroy'])
        ->name('menu.destroy');


    Route::post('dashboard/absensi', [DashboardController::class, 'handleSubmit'])
        ->name('dashboard.absensi.submit');

    Route::get('/master-data/recipes', [RecipeController::class, 'index'])
        ->name('recipes.index');
});

Route::middleware(['auth', 'verified',])->group(function () {

    Route::get('/master-data/bahan-baku', [BahanBakuController::class, 'index'])
        ->name('bahan-baku.index');

    Route::post('/master-data/bahan-baku', [BahanBakuController::class, 'store'])
        ->name('bahan-baku.store');

    Route::put('/master-data/bahan-baku/{kode}', [BahanBakuController::class, 'update'])
        ->name('bahan-baku.update');

    Route::delete('/master-data/bahan-baku/{kode}', [BahanBakuController::class, 'destroy'])
        ->name('bahan-baku.destroy');

    Route::post('/master-data/recipes', [RecipeController::class, 'store'])
        ->name('recipes.store');


    Route::put('/master-data/recipes/{id}', [RecipeController::class, 'update'])
        ->name('recipes.update');

    Route::delete('/master-data/recipes/{id}', [RecipeController::class, 'destroy'])
        ->name('recipes.destroy');

    Route::get('/cash-flow/cash-in', [CashInController::class, 'index'])
        ->name('cash-in.index');

    Route::post('/cash-flow/cash-in', [CashInController::class, 'store'])
        ->name('cash-in.store');

    Route::put('/cash-flow/cash-in/{cashIn}', [CashInController::class, 'update'])
        ->name('cash-in.update');

    Route::delete('/cash-flow/cash-in/{cashIn}', [CashInController::class, 'destroy'])
        ->name('cash-in.destroy');

    Route::get('/cash-flow/cash-out', [CashOutController::class, 'index'])
        ->name('cash-out.index');

    Route::post('/cash-flow/cash-out', [CashOutController::class, 'store'])
        ->name('cash-out.store');

    Route::get('/cash-flow/operational', [OperationalController::class, 'index'])
        ->name('operational.index');

    Route::post('/cash-flow/operational', [OperationalController::class, 'store'])
        ->name('operational.store');

    Route::put('/cash-flow/operational/{operational}', [OperationalController::class, 'update'])
        ->name('operational.update');

    Route::delete('/cash-flow/operational/{operational}', [OperationalController::class, 'destroy'])
        ->name('operational.destroy');


    Route::get('/stock-opname/{start?}/{end?}', [StockOpnameController::class, 'index'])
        ->name('stock-opname.index');

    Route::get('/stock-movements', [StockMovementController::class, 'index'])
        ->name('stock-movements.index');

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->name('activity-logs.index');

    Route::get('/cash-flow/bank-accounts', [BankAccountController::class, 'index'])
        ->name('bank-accounts.index');
    Route::post('/cash-flow/bank-accounts', [BankAccountController::class, 'store'])
        ->name('bank-accounts.store');
    Route::post('/cash-flow/bank-accounts/{bankAccount}/mutations', [BankAccountController::class, 'storeMutation'])
        ->name('bank-accounts.mutations.store');
    Route::post('/cash-flow/bank-accounts/{bankAccount}/reset-balance', [BankAccountController::class, 'resetBalance'])
        ->name('bank-accounts.reset-balance');

    Route::get('/cash-flow/bank-imports', [BankImportController::class, 'index'])
        ->name('bank-imports.index');
    Route::post('/cash-flow/bank-imports/preview', [BankImportController::class, 'previewStore'])
        ->name('bank-imports.preview');
    Route::post('/cash-flow/bank-imports/commit', [BankImportController::class, 'commit'])
        ->name('bank-imports.commit');
    Route::post('/cash-flow/bank-imports/cancel', [BankImportController::class, 'cancel'])
        ->name('bank-imports.cancel');

    Route::get('/cash-flow/settlements', [PaymentSettlementController::class, 'index'])
        ->name('settlements.index');
    Route::post('/cash-flow/settlements', [PaymentSettlementController::class, 'store'])
        ->name('settlements.store');

    Route::get('/settings/whatsapp', [WhatsAppController::class, 'index'])
        ->name('whatsapp.index');
    Route::get('/settings/whatsapp/status', [WhatsAppController::class, 'status'])
        ->name('whatsapp.status');
    Route::get('/settings/whatsapp/qr', [WhatsAppController::class, 'qr'])
        ->name('whatsapp.qr');
    Route::post('/settings/whatsapp/start', [WhatsAppController::class, 'start'])
        ->name('whatsapp.start');
    Route::post('/settings/whatsapp/logout', [WhatsAppController::class, 'logout'])
        ->name('whatsapp.logout');
    Route::post('/settings/whatsapp/notifications', [WhatsAppController::class, 'updateNotifications'])
        ->name('whatsapp.notifications.update');

    Route::get('/period-closings', [PeriodClosingController::class, 'index'])
        ->name('period-closings.index');
    Route::post('/period-closings', [PeriodClosingController::class, 'store'])
        ->name('period-closings.store');
    Route::delete('/period-closings/{periodClosing}', [PeriodClosingController::class, 'destroy'])
        ->name('period-closings.destroy');

    Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])
        ->name('stock-adjustments.index');

    Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])
        ->name('stock-adjustments.store');

    Route::get('/waste', [WasteController::class, 'index'])
        ->name('waste.index');

    Route::post('/waste', [WasteController::class, 'store'])
        ->name('waste.store');


    Route::get('/report/{start?}/{end?}', [ReportController::class, 'index'])
        ->name('report.index');

    Route::post('/payroll-payments', [PayrollPaymentController::class, 'store'])
        ->name('payroll-payments.store');

    Route::delete('/payroll-payments/{payment}', [PayrollPaymentController::class, 'destroy'])
        ->name('payroll-payments.destroy');
});

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
