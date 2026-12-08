<?php

use App\Http\Controllers\ChapterController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\VoteController;
use App\Http\Middleware\RequireAdminToken;
use Illuminate\Support\Facades\Route;

/*
| API de Telón (prefijo /api). Público: ver la función y votar. Operador: Bearer ADMIN_TOKEN.
*/

Route::get('/shows/{showId}', [ShowController::class, 'show'])->name('shows.show');
Route::get('/shows/{showId}/mural', [ShowController::class, 'mural'])->name('shows.mural');
Route::get('/shows/{showId}/stats', [ShowController::class, 'stats'])->name('shows.stats');
Route::get('/shows/{showId}/events', [ShowController::class, 'events'])->name('shows.events');
Route::post('/chapters/{chapterId}/votes', [VoteController::class, 'store'])
    ->middleware('throttle:votes')
    ->name('chapters.votes.store');
Route::get('/votes/{paymentRequestId}', [VoteController::class, 'show'])->name('votes.show');
Route::post('/simulator/payments', [SimulatorController::class, 'pay'])
    ->middleware('throttle:votes')
    ->name('simulator.pay');

Route::middleware(RequireAdminToken::class)->group(function (): void {
    Route::get('/shows', [ShowController::class, 'index'])->name('shows.index');
    Route::post('/shows', [ShowController::class, 'store'])->name('shows.store');
    Route::post('/shows/{showId}/advance', [ShowController::class, 'advance'])->name('shows.advance');
    Route::post('/chapters/{chapterId}/close', [ChapterController::class, 'close'])->name('chapters.close');
    Route::post('/operator/reconcile', [OperatorController::class, 'reconcile'])->name('operator.reconcile');
    Route::post('/simulator/crowd', [SimulatorController::class, 'crowd'])->name('simulator.crowd');
    Route::get('/operator/health', [OperatorController::class, 'health'])->name('operator.health');
    Route::get('/operator/webhooks', [OperatorController::class, 'webhooks'])->name('operator.webhooks');
});
