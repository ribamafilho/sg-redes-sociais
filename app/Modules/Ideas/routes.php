<?php

use App\Modules\Ideas\Http\Controllers\IdeaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('ideias')->name('ideas.')->group(function () {
    Route::get('/', [IdeaController::class, 'index'])->name('index');
    Route::post('/gerar', [IdeaController::class, 'generate'])->name('generate');
    Route::get('/perfil', [IdeaController::class, 'profile'])->name('profile');
    Route::put('/perfil', [IdeaController::class, 'saveProfile'])->name('profile.save');
    Route::get('/{idea}', [IdeaController::class, 'show'])->name('show');
    Route::post('/{idea}/situacao', [IdeaController::class, 'setStatus'])->name('status');
});
