<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'CAT Computer Point — Public API',
        'docs' => 'See /api/ping for health; /api for endpoints.',
    ]);
});
