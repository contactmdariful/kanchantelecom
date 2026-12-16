<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SalesController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/active-shop', [AuthController::class, 'setActiveShop']);

    Route::post('/sales/pos', [SalesController::class, 'completePosSale']);
    Route::post('/sales/{sale}/cancel', [SalesController::class, 'cancelSale']);
});
