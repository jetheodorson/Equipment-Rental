<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'app' => 'Equipment Rental',
        'backend' => 'Laravel',
        'status' => 'up',
    ]);
});