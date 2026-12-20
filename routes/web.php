<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardUsersController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\TapinController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WooOrdersExportController;
use App\Http\Middleware\DashboardAccess;
use App\Http\Middleware\ResponseHeaders;
use Illuminate\Support\Facades\Route;

Route::middleware(ResponseHeaders::class)->group(function (): void {
    Route::get('/', [DashboardController::class, 'home'])->name('home');
    Route::post('/', [DashboardController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/logout', [DashboardController::class, 'logout'])->name('logout');

    Route::middleware(DashboardAccess::class)->group(function (): void {
        Route::view('/settings', 'settings', ['section' => 'settings'])->middleware(DashboardAccess::class.':settings')->name('settings');
        Route::view('/postal', 'tester', ['section' => 'postal'])->middleware(DashboardAccess::class.':postal')->name('postal');
        Route::view('/woocommerce', 'tester', ['section' => 'woocommerce'])->middleware(DashboardAccess::class.':view.woo')->name('woocommerce');
        Route::view('/mixin', 'tester', ['section' => 'mixin'])->middleware(DashboardAccess::class.':view.mixin')->name('mixin');
        Route::post('/mixin/export', WooOrdersExportController::class)->middleware(DashboardAccess::class.':view.mixin')->name('mixin.export');
        Route::post('/woocommerce/export', WooOrdersExportController::class)->middleware(DashboardAccess::class.':view.woo')->name('woocommerce.export');
        Route::match(['GET', 'POST'], '/api/{service}/{action}', TapinController::class)
            ->whereIn('service', ['post', 'tipax', 'rail', 'woo', 'mixin'])
            ->whereIn('action', [
                'profiles', 'profile-details', 'profile-order', 'remove', 'run', 'details', 'drafts',
                'order-options', 'order-products', 'order-variations', 'create-orders', 'create-status', 'order-detail',
            ]);
        Route::prefix('users')->name('users.')->controller(DashboardUsersController::class)->group(function (): void {
            Route::get('/', 'index')->middleware(DashboardAccess::class.':users')->name('index');
            Route::get('/create', 'create')->middleware(DashboardAccess::class.':user.create')->name('create');
            Route::post('/', 'store')->middleware(DashboardAccess::class.':user.create')->name('store');
            Route::get('/{id}/edit', 'edit')->whereNumber('id')->middleware(DashboardAccess::class.':user.edit')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->middleware(DashboardAccess::class.':user.edit')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware(DashboardAccess::class.':user.delete')->name('destroy');
        });
        Route::prefix('wallet')->name('wallet.')->middleware(DashboardAccess::class.':wallet')->group(function (): void {
            Route::get('/', [WalletController::class, 'index'])->name('index');
            Route::post('/run', [WalletController::class, 'run'])->name('run');
        });
        Route::prefix('financial')->name('financial.')->middleware(DashboardAccess::class.':view.financial')->group(function (): void {
            Route::match(['GET', 'POST'], '/', [FinanceController::class, 'index'])->name('index');
            Route::post('/upload', [FinanceController::class, 'upload'])->name('upload');
            Route::post('/process', [FinanceController::class, 'process'])->name('process');
            Route::post('/report', [FinanceController::class, 'report'])->name('report');
            Route::post('/export', [FinanceController::class, 'export'])->name('export');
        });
    });
});
