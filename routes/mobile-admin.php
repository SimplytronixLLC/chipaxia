<?php

use App\Http\Controllers\Admin\MobileAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'admin', 'throttle:60,1'])->group(function () {
    Route::get('/mobile-admin', [MobileAdminController::class, 'index'])->name('mobile-admin');
    Route::get('/mobile-admin/summary', [MobileAdminController::class, 'summary']);
    Route::get('/mobile-admin/modules/{module}', [MobileAdminController::class, 'module'])->where('module', '[a-z]+');
});
