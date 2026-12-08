<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['app' => 'Telón', 'docs' => 'README.md']));

Route::get('/healthz', fn () => response()->json([
    'ok' => true,
    'pey' => config('telon.pey.mode'),
    'writer' => config('telon.story.writer'),
]))->name('healthz');
