<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// First-party React SPA session authentication.
Route::prefix('api')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/session', [AuthController::class, 'session']);
});
