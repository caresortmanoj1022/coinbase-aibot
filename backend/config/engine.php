<?php

return [
    // "live": read the running paper engine's database. "replay": serve a recorded session
    // (for hosts that cannot run the Python engine, e.g. shared hosting).
    'mode' => env('ENGINE_MODE', 'live'),

    'replay_file' => env('ENGINE_REPLAY_FILE', resource_path('demo/demo_session.json')),
];
