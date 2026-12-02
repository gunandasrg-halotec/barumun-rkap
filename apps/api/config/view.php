<?php

return [
    // SRS-01: direktori cache Blade dibuat otomatis saat /up dibuka.
    'compiled' => env('VIEW_COMPILED_PATH', storage_path('framework/views')),
];
