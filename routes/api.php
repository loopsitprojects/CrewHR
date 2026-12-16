<?php

use App\Http\Controllers\Api\ExternalLieuLeaveController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/lieu-leave/allocate', [ExternalLieuLeaveController::class, 'allocate'])
    ->name('api.integrations.lieu-leave.allocate');

Route::get('/holidays', function (\Illuminate\Http\Request $request) {
    $query = \Modules\Leave\Models\Holiday::orderBy('date');
    if ($request->filled('year')) {
        $query->whereYear('date', (int) $request->query('year'));
    }

    return response()->json([
        'status' => 'ok',
        'data' => $query->get(['id', 'name', 'date', 'type']),
    ]);
});
