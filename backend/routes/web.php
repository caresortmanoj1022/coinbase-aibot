<?php

use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

// Browser version of the app screens (the Flutter app uses the same API).
Route::get('/', function (EngineSource $engine) {
    return view('app', [
        'recordedAt' => $engine instanceof ReplayEngineSource
            ? Carbon::parse($engine->recordedAt())->utc()->format('j M Y, H:i').' UTC'
            : null,
    ]);
});
