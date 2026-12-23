<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportController as AdminImportController;
use App\Http\Controllers\Admin\PartController as AdminPartController;
use App\Http\Controllers\Admin\ReplacementController as AdminReplacementController;
use App\Http\Controllers\Admin\SourcingLogController as AdminSourcingLogController;
use App\Http\Controllers\Admin\SourcingRequestController as AdminSourcingRequestController;
use App\Http\Controllers\Admin\StockOfferController;
use App\Http\Controllers\SourcingRequestController;
use App\Http\Controllers\SurplusController;
use App\Http\Controllers\WatchlistController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('parts', AdminPartController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('replacements', AdminReplacementController::class)->only(['index', 'store', 'destroy']);
        Route::resource('rfqs', AdminSourcingRequestController::class)->only(['index', 'update']);

        Route::post('imports', [AdminImportController::class, 'store'])->name('imports.store');
        Route::post('sourcing-logs', [AdminSourcingLogController::class, 'store'])->name('sourcing-logs.store');

        Route::get('/surplus', [StockOfferController::class, 'index'])->name('surplus.index');
        Route::post('/surplus', [StockOfferController::class, 'store'])->name('surplus.store');
        Route::put('/surplus/{stockOffer}', [StockOfferController::class, 'update'])->name('surplus.update');
        Route::delete('/surplus/{stockOffer}', [StockOfferController::class, 'destroy'])->name('surplus.destroy');
    });

require __DIR__.'/settings.php';
Route::inertia('/', 'Welcome')->name('home');
Route::middleware(['auth', 'verified'])->get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
