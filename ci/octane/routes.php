<?php

// Appended to a fresh laravel/laravel app's routes/web.php by
// ci/octane/run.sh, after ci/app/routes.php: what the worker that served
// the request holds, so the script can check that each worker connects
// once however many requests it serves.

\Illuminate\Support\Facades\Route::get('/worker', function () {
    \Illuminate\Support\Facades\Cache::get('octane-probe');

    return response()->json(infinispan_process_info());
});
