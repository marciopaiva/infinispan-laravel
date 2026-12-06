<?php

// Appended to a fresh laravel/laravel app's routes/web.php by the CI
// "app" job: one request that uses the cache store, the session driver
// and a lock, the way an application would.

// Fully qualified names, since routes/web.php already has its own use
// statements.
\Illuminate\Support\Facades\Route::get('/smoke', function () {
    return response()->json([
        'store' => get_class(\Illuminate\Support\Facades\Cache::getStore()),
        'session' => get_class(session()->getHandler()),
        'hits' => \Illuminate\Support\Facades\Cache::increment('smoke-hits'),
        'mine' => session()->increment('mine'),
        'remembered' => \Illuminate\Support\Facades\Cache::remember('smoke-remembered', 60, fn () => 'first'),
        'lock' => \Illuminate\Support\Facades\Cache::lock('smoke-lock', 10)->get(fn () => 'held'),
    ]);
});
