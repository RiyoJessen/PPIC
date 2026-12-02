<?php

use App\Http\Controllers\AiForecastingController;
use Illuminate\Support\Facades\Route;

Route::prefix('ai')->group(function () {
    Route::get('/analyze', [AiForecastingController::class, 'analyze']);
    Route::get('/price-forecast', [AiForecastingController::class, 'forecastPrice']);
});
