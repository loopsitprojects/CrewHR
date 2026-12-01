<?php

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\AttendanceController;
use Modules\Attendance\Http\Controllers\AttendanceWebhookController;

Route::post('attendance-webhook', [AttendanceWebhookController::class, 'handle'])
    ->name('api.attendance.webhook');

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('attendances', AttendanceController::class)->names('api.attendance');
});
