<?php

use App\Http\Controllers\Api\ExternalLieuLeaveController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/lieu-leave/allocate', [ExternalLieuLeaveController::class, 'allocate'])
    ->name('api.integrations.lieu-leave.allocate');
