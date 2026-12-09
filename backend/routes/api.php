<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\InstallmentController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PlanningController;
use App\Http\Controllers\Api\V1\RecurrenceController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SummaryController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\TransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
| Carregada pelo bootstrap/app.php com o prefixo /api e o grupo "api".
| Documentação gerada automaticamente em /docs/api (ambiente local).
*/

Route::prefix('v1')->name('v1.')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::middleware('throttle:password-reset')->group(function () {
        Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
        Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:auth')->name('auth.password');

        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('accounts', AccountController::class);
        Route::get('invoices', [InvoiceController::class, 'due'])->name('invoices.due');
        Route::get('accounts/{account}/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('accounts/{account}/invoices/{month}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('accounts/{account}/invoices/{month}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::apiResource('transfers', TransferController::class);
        Route::get('installments', [InstallmentController::class, 'index'])->name('installments.index');
        Route::post('installments/{group}/settle', [InstallmentController::class, 'settle'])->name('installments.settle');
        Route::get('imports/template', [ImportController::class, 'template'])->name('imports.template');
        Route::middleware('throttle:imports')->group(function () {
            Route::post('imports/preview', [ImportController::class, 'preview'])->name('imports.preview');
            Route::post('imports/commit', [ImportController::class, 'commit'])->name('imports.commit');
        });
        Route::get('assistant', AssistantController::class)->name('assistant');
        Route::get('planning', [PlanningController::class, 'show'])->name('planning.show');
        Route::put('planning/settings', [PlanningController::class, 'updateSettings'])->name('planning.settings');
        Route::put('budgets/{category}', [PlanningController::class, 'updateBudget'])->name('budgets.update');
        Route::put('transactions/{transaction}/type', [TransactionController::class, 'changeType'])->name('transactions.type');
        Route::apiResource('transactions', TransactionController::class);
        Route::apiResource('recurrences', RecurrenceController::class);
        Route::get('summary', SummaryController::class)->name('summary');
        Route::get('reports/distribution', [ReportController::class, 'distribution'])->name('reports.distribution');
        Route::get('reports/overview', [ReportController::class, 'overview'])->name('reports.overview');
    });
});
