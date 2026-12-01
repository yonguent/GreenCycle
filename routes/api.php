<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TreeController;

Route::post('/register', [\App\Http\Controllers\Api\V1\AuthController::class, 'register']);
Route::post('/login', [\App\Http\Controllers\Api\V1\AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/trees', [TreeController::class, 'store']);
    Route::get('/trees', [TreeController::class, 'index']);
    Route::get('/trees/{tree}', [TreeController::class, 'show']);
    Route::put('/trees/{tree}', [TreeController::class, 'update']);
    Route::delete('/trees/{tree}', [TreeController::class, 'destroy']);
    Route::post('/trees/{tree}/care', [TreeController::class, 'care']);
});