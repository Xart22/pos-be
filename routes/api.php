<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BahanBakuController;
use App\Http\Controllers\API\CashOutController;
use App\Http\Controllers\API\CategoriController;
use App\Http\Controllers\API\MenuController;
use App\Http\Controllers\API\PoolPrinter;
use App\Http\Controllers\API\RedeemController;
use App\Http\Controllers\API\SettingsController;
use App\Http\Controllers\API\TransactionController;
use App\Http\Controllers\API\UtilsController;
use App\Http\Controllers\API\VariantController;
use App\Http\Controllers\API\WasteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// POS device routes (no token/login UI).
// IMPORTANT: restrict this API to the POS network/firewall in production.
Route::get('/start-open-cash-drawer', [AuthController::class, 'startOpenCashDrawer']);
Route::post('/start-open-cash-drawer', [AuthController::class, 'updateOpenCashDrawer']);
Route::post('/start-open-cash-drawer/close', [AuthController::class, 'closeOpenCashDrawer']);

Route::prefix('/categories')->group(function () {
    Route::get('/', [CategoriController::class, 'index']);
    Route::post('/store', [CategoriController::class, 'store']);
    Route::post('/update/{id}', [CategoriController::class, 'update']);
    Route::delete('/delete/{id}', [CategoriController::class, 'destroy']);
});

Route::prefix('/variants')->group(function () {
    Route::get('/', [VariantController::class, 'index']);
    Route::post('/store', [VariantController::class, 'store']);
    Route::post('/update/{id}', [VariantController::class, 'update']);
    Route::delete('/delete/{id}', [VariantController::class, 'destroy']);
});

Route::prefix('/menu')->group(function () {
    Route::get('/', [MenuController::class, 'index']);
    Route::post('/store', [MenuController::class, 'store']);
    Route::post('/update/{id}', [MenuController::class, 'update']);
});

Route::prefix('/settings')->group(function () {
    Route::get('/', [SettingsController::class, 'index']);
    Route::post('/', [SettingsController::class, 'store']);
    Route::put('/', [SettingsController::class, 'update']);
    Route::delete('/delete/{id}', [SettingsController::class, 'destroy']);
});

Route::prefix('/transactions')->group(function () {
    Route::get('/order-number', [TransactionController::class, 'getOrderNumber']);
    Route::post('/process', [TransactionController::class, 'processTransaction']);
    Route::get('/open-bills', [TransactionController::class, 'getOpenBills']);
    Route::post('/open-bill', [TransactionController::class, 'openBill']);
    Route::post('/open-bill/{orderId}/items', [TransactionController::class, 'addOpenBillItems']);
    Route::post('/open-bill/{orderId}/settle', [TransactionController::class, 'settleOpenBill']);
    Route::get('/get-trasactions-today', [TransactionController::class, 'getTodayTransactions']);
    Route::get('/get-transaction/{id}', [TransactionController::class, 'getTransactionsById']);
});

Route::prefix('/redeem')->group(function () {
    Route::post('/process', [RedeemController::class, 'process']);
});

Route::prefix('/wastes')->group(function () {
    Route::get('/', [WasteController::class, 'index']);
    Route::post('/', [WasteController::class, 'store']);
});

Route::prefix('/cash-outs')->group(function () {
    Route::get('/ingredients', [CashOutController::class, 'ingredients']);
    Route::get('/bank-accounts', [CashOutController::class, 'bankAccounts']);
    Route::get('/', [CashOutController::class, 'index']);
    Route::post('/', [CashOutController::class, 'store']);
});

Route::get('/pool-print-kitchen', [PoolPrinter::class, 'index']);
Route::post('/pool-print-kitchen/{id}/mark-printed', [PoolPrinter::class, 'update']);

// Protected endpoints (not used by the POS app).
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::prefix('/ingredients')->group(function () {
        Route::get('/', [BahanBakuController::class, 'index']);
        Route::get('/{id}', [BahanBakuController::class, 'show']);
        Route::post('/store', [BahanBakuController::class, 'store']);
        Route::put('/update/{id}', [BahanBakuController::class, 'update']);
        Route::delete('/delete/{id}', [BahanBakuController::class, 'destroy']);
    });

    Route::prefix('/unit')->group(function () {
        Route::get('/', [BahanBakuController::class, 'index']);
    });

    Route::get('/merge', [UtilsController::class, 'tes']);
});
