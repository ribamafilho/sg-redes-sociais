<?php

use App\Modules\System\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->get('/saude', [SystemController::class, 'health'])->name('health');

Route::middleware(['web', 'auth'])->prefix('sistema')->name('system.')->group(function () {
    Route::get('/', [SystemController::class, 'index'])->name('index');
    Route::post('/alertas/{alert}/resolver', [SystemController::class, 'resolveAlert'])->name('alerts.resolve');
    Route::post('/backup', [SystemController::class, 'backupNow'])->name('backup');
    Route::get('/backup/{file}', [SystemController::class, 'download'])->name('backup.download');
    Route::post('/backup/{file}/restaurar', [SystemController::class, 'restore'])->name('backup.restore');
    Route::post('/backup/{file}/recuperar', [SystemController::class, 'recover'])->name('backup.recover');
    Route::post('/backup-enviar', [SystemController::class, 'upload'])->name('backup.upload');
});
