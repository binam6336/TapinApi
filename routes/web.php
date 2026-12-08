<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\TapinController;
use App\Http\Middleware\DashboardAccess;
use App\Http\Middleware\ResponseHeaders;
use Illuminate\Support\Facades\Route;

Route::middleware(ResponseHeaders::class)->group(function (): void {
    Route::get('/', [DashboardController::class, 'home'])->name('home');
    Route::post('/', [DashboardController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/logout', [DashboardController::class, 'logout'])->name('logout');

    Route::middleware(DashboardAccess::class)->group(function (): void {
        Route::prefix('assistant')->name('assistant.')->group(function (): void {
            Route::view('/', 'assistant')->name('index');
            Route::post('/chat', [AssistantController::class, 'chat'])->middleware('throttle:20,1')->name('chat');
            Route::get('/knowledge', [AssistantController::class, 'index'])->name('knowledge');
            Route::get('/knowledge/{id}', [AssistantController::class, 'show'])->whereNumber('id')->name('entry');
            Route::patch('/knowledge/{id}', [AssistantController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/knowledge/{id}', [AssistantController::class, 'destroy'])->whereNumber('id')->name('destroy');
            Route::match(['GET', 'PUT'], '/rules', [AssistantController::class, 'rules'])->name('rules');
        });
        Route::view('/postal', 'tester', ['section' => 'postal'])->name('postal');
        Route::view('/woocommerce', 'tester', ['section' => 'woocommerce'])->name('woocommerce');
        Route::match(['GET', 'POST'], '/api/{service}/{action}', TapinController::class)
            ->whereIn('service', ['post', 'tipax', 'rail', 'woo'])
            ->whereIn('action', [
                'profiles', 'profile-details', 'profile-order', 'remove', 'run', 'details', 'drafts',
                'order-options', 'order-products', 'order-variations', 'create-orders', 'create-status',
            ]);
        Route::prefix('financial')->name('financial.')->group(function (): void {
            Route::match(['GET', 'POST'], '/', [FinanceController::class, 'index'])->name('index');
            Route::post('/upload', [FinanceController::class, 'upload'])->name('upload');
            Route::post('/process', [FinanceController::class, 'process'])->name('process');
            Route::post('/report', [FinanceController::class, 'report'])->name('report');
            Route::post('/export', [FinanceController::class, 'export'])->name('export');
        });
    });
});
