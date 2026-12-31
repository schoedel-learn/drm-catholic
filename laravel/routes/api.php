<?php

use App\Http\Controllers\Api\V1\ContactPositionController;
use App\Http\Controllers\Api\V1\DioceseController;
use App\Http\Controllers\Api\V1\GooglePlacesController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\RoleDefinitionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class)->name('api.v1.health');
    Route::get('dioceses/search', [DioceseController::class, 'search']);
    Route::get('roles', [RoleDefinitionController::class, 'index']);
    Route::get('google-places/search', [GooglePlacesController::class, 'search']);
    Route::get('google-places/details', [GooglePlacesController::class, 'details']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('contacts/{contact}/positions', [ContactPositionController::class, 'index']);
        Route::post('contacts/{contact}/positions', [ContactPositionController::class, 'store']);
        Route::patch('contact-positions/{position}', [ContactPositionController::class, 'update']);
        Route::delete('contact-positions/{position}', [ContactPositionController::class, 'destroy']);
    });
});
