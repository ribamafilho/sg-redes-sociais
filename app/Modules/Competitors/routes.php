<?php

use App\Modules\Competitors\Http\Controllers\CompetitorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('concorrentes')->name('competitors.')->group(function () {
    Route::get('/', [CompetitorController::class, 'index'])->name('index');
    Route::post('/', [CompetitorController::class, 'store'])->name('store');
    Route::get('/{competitor}', [CompetitorController::class, 'show'])->name('show');
    Route::post('/{competitor}/atualizar', [CompetitorController::class, 'refresh'])->name('refresh');
    Route::delete('/{competitor}', [CompetitorController::class, 'destroy'])->name('destroy');
});
