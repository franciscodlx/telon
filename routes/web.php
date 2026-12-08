<?php

use App\Http\Controllers\MediaController;
use App\Http\Controllers\PageController;
use App\Http\Middleware\ContentSecurityPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Pantallas (React): inicio, operador, escenario (pantalla grande), mural y voto (celular).
*/

Route::middleware(ContentSecurityPolicy::class)->group(function (): void {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/operador', [PageController::class, 'operator'])->name('operator');
    Route::get('/f/{showId}', [PageController::class, 'stage'])->where('showId', '[0-9A-Za-z]{1,64}')->name('stage');
    Route::get('/m/{showId}', [PageController::class, 'mural'])->where('showId', '[0-9A-Za-z]{1,64}')->name('mural');
    Route::get('/v/{showId}', [PageController::class, 'vote'])->where('showId', '[0-9A-Za-z]{1,64}')->name('vote');
});

Route::get('/media/chapters/{chapterId}', [MediaController::class, 'chapter'])
    ->where('chapterId', '[0-9A-Za-z]{1,64}')->name('media.chapter');

Route::get('/healthz', fn () => response()->json([
    'ok' => true,
    'db' => rescue(fn () => DB::select('select 1') !== [], false, report: false),
    'pey' => config('telon.pey.mode'),
    'writer' => config('telon.story.writer'),
    'realtime' => config('broadcasting.default'),
]))->name('healthz');
