<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModelController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\ReplacementController;
use App\Http\Controllers\SourcingRequestController;
use App\Http\Controllers\SurplusController;
use App\Http\Controllers\WatchlistController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

// On-demand MPN part intelligence & enrichment
Route::post('/parts/search', [PartController::class, 'search'])->name('parts.search');
Route::get('/parts/{slug}', [PartController::class, 'show'])->name('parts.show');

// Verified sourcing catalog, anonymous OEM surplus & drop-in cross references
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{part}', [CatalogController::class, 'show'])->name('catalog.show');
Route::get('/replacements', [ReplacementController::class, 'index'])->name('replacements.index');
Route::get('/surplus', [SurplusController::class, 'index'])->name('surplus.index');
Route::get('/surplus/{offer}', [SurplusController::class, 'show'])->name('surplus.show');
Route::get('/model', [ModelController::class, 'index'])->name('model');

// Public RFQ intake & confirmation
Route::get('/rfq', [SourcingRequestController::class, 'create'])->name('rfq.create');
Route::post('/rfq', [SourcingRequestController::class, 'store'])->name('rfq.store');
Route::get('/rfq/confirmation/{reference}', [SourcingRequestController::class, 'confirmation'])->name('rfq.confirmation');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'index'])->name('dashboard');
    Route::get('requests', [SourcingRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/{sourcingRequest}', [SourcingRequestController::class, 'show'])->name('requests.show');
    Route::post('catalog/{part}/watch', [WatchlistController::class, 'toggle'])->name('catalog.watch');
});

require __DIR__.'/settings.php';
