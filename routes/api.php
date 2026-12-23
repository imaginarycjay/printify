<?php

use App\Http\Controllers\Api\PrintBridgeController;
use Illuminate\Support\Facades\Route;

Route::prefix('print-bridge')
    ->name('api.print-bridge.')
    ->middleware('throttle:120,1')
    ->group(function (): void {
        Route::post('heartbeat', [PrintBridgeController::class, 'heartbeat'])->name('heartbeat');
        Route::post('jobs/next', [PrintBridgeController::class, 'nextJob'])->name('next');
        Route::get('jobs/{job}/document', [PrintBridgeController::class, 'document'])->name('document');
        Route::post('jobs/{job}/status', [PrintBridgeController::class, 'updateStatus'])->name('status');
    });
