<?php

use App\Http\Controllers\Support\TicketController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])
    ->prefix('support')
    ->name('support.')
    ->group(function () {
        Route::get('/tickets', [TicketController::class, 'index'])
            ->name('tickets.index');

        Route::get('/tickets/create', [TicketController::class, 'create'])
            ->name('tickets.create');

        Route::post('/tickets', [TicketController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('tickets.store');

        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
            ->name('tickets.show');

        Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])
            ->middleware('throttle:30,1')
            ->name('tickets.reply');

        Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])
            ->middleware('throttle:10,1')
            ->name('tickets.reopen');

        Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])
            ->middleware('throttle:10,1')
            ->name('tickets.close');
    });