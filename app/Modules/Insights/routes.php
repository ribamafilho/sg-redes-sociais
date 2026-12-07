<?php

use App\Modules\Insights\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/painel', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/painel/{account}/sincronizar', [DashboardController::class, 'sync'])->name('insights.sync');
});
