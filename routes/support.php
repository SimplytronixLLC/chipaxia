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

Route::middleware(['auth', 'verified', 'admin'])
    ->prefix('admin/support')
    ->name('admin.support.')
    ->group(function () {

        Route::get('/', [\App\Http\Controllers\Admin\SupportTicketController::class, 'index'])
            ->name('index');

        Route::get('/deliveries', [\App\Http\Controllers\Admin\SupportDeliveryController::class, 'index'])->name('deliveries');

        Route::get('/{ticket}', [\App\Http\Controllers\Admin\SupportTicketController::class, 'show'])
            ->name('show');

        Route::post('/{ticket}/reply', [\App\Http\Controllers\Admin\SupportTicketController::class, 'reply'])
            ->middleware('throttle:30,1')
            ->name('reply');

        Route::post('/{ticket}/note', [\App\Http\Controllers\Admin\SupportTicketController::class, 'note'])
            ->middleware('throttle:30,1')
            ->name('note');

        Route::post('/{ticket}/status', [\App\Http\Controllers\Admin\SupportTicketController::class, 'status'])
            ->middleware('throttle:30,1')
            ->name('status');

        Route::post('/{ticket}/priority', [\App\Http\Controllers\Admin\SupportTicketController::class, 'priority'])
            ->middleware('throttle:30,1')
            ->name('priority');

        Route::post('/{ticket}/assign', [\App\Http\Controllers\Admin\SupportTicketController::class, 'assign'])
            ->middleware('throttle:30,1')
            ->name('assign');
    });

Route::middleware(['auth', 'verified'])
    ->get(
        '/support/attachments/{attachment}/download',
        [\App\Http\Controllers\Support\AttachmentController::class, 'download']
    )
    ->middleware('throttle:60,1')
    ->name('support.attachments.download');

Route::middleware(['auth','verified'])->group(function () {
 Route::get('/help', [\App\Http\Controllers\Support\HelpController::class,'index']);
 Route::get('/help/articles', [\App\Http\Controllers\Support\HelpController::class,'index']);
 Route::get('/help/articles/{article}', [\App\Http\Controllers\Support\HelpController::class,'show'])->whereNumber('article');
 Route::get('/help/assistant', [\App\Http\Controllers\Support\HelpController::class,'assistant']);
 Route::post('/help/assistant', [\App\Http\Controllers\Support\HelpController::class,'ask'])->middleware('throttle:20,1');
});
Route::middleware(['auth','verified','admin'])->group(function () {
 Route::get('/admin/knowledge-base', [\App\Http\Controllers\Support\HelpController::class,'admin']);
 Route::post('/admin/knowledge-base', [\App\Http\Controllers\Support\HelpController::class,'save'])->middleware('throttle:30,1');
 Route::put('/admin/knowledge-base/{article}', [\App\Http\Controllers\Support\HelpController::class,'save'])->whereNumber('article')->middleware('throttle:30,1');
});
