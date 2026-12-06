<?php

// Appended to a fresh laravel/laravel app's routes/web.php by the CI
// "app" job: one request that uses the cache store, the session driver
// and a lock, the way an application would.

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::get('/smoke', function () {
    return response()->json([
        'store' => get_class(Cache::getStore()),
        'session' => get_class(session()->getHandler()),
        'hits' => Cache::increment('smoke-hits'),
        'mine' => session()->increment('mine'),
        'remembered' => Cache::remember('smoke-remembered', 60, fn () => 'first'),
        'lock' => Cache::lock('smoke-lock', 10)->get(fn () => 'held'),
    ]);
});
