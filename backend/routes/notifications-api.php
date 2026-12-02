<?php

use App\Http\Controllers\Api\V1\Notifications\InboxController;
use App\Http\Controllers\Api\V1\Notifications\InstallationController;
use App\Http\Controllers\Api\V1\Notifications\PreferencesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'auth.device'])->group(function (): void {
    Route::put('/me/push-installations/{installationId}', [InstallationController::class, 'update'])->whereUuid('installationId');
    Route::delete('/me/push-installations/{installationId}', [InstallationController::class, 'destroy'])->whereUuid('installationId');
    Route::get('/me/notification-preferences', [PreferencesController::class, 'show']);
    Route::put('/me/notification-preferences', [PreferencesController::class, 'update']);
    Route::get('/notifications', [InboxController::class, 'index']);
    Route::get('/notifications/unread-count', [InboxController::class, 'count']);
    Route::put('/notifications/read-all', [InboxController::class, 'readAll']);
    Route::get('/notifications/{id}', [InboxController::class, 'show'])->whereUuid('id');
    Route::put('/notifications/{id}/read', [InboxController::class, 'read'])->whereUuid('id');
});
