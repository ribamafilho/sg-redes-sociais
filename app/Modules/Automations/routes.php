<?php

use App\Modules\Automations\Http\Controllers\AutomationController;
use App\Modules\Automations\Http\Controllers\CommentRuleController;
use App\Modules\Automations\Http\Controllers\DmFlowController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('automacoes')->name('automations.')->group(function () {
    Route::get('/', [AutomationController::class, 'index'])->name('index');
    Route::put('/ajustes', [AutomationController::class, 'saveSettings'])->name('settings');
    Route::post('/ligar/{area}', [AutomationController::class, 'toggle'])->name('toggle');
    Route::post('/comentarios/{action}/cancelar', [AutomationController::class, 'cancelComment'])->name('comments.cancel');

    Route::get('/regras/nova', [CommentRuleController::class, 'create'])->name('rules.create');
    Route::post('/regras', [CommentRuleController::class, 'store'])->name('rules.store');
    Route::get('/regras/{rule}', [CommentRuleController::class, 'edit'])->name('rules.edit');
    Route::put('/regras/{rule}', [CommentRuleController::class, 'update'])->name('rules.update');
    Route::post('/regras/{rule}/alternar', [CommentRuleController::class, 'toggle'])->name('rules.toggle');
    Route::delete('/regras/{rule}', [CommentRuleController::class, 'destroy'])->name('rules.destroy');

    Route::get('/fluxos/novo', [DmFlowController::class, 'create'])->name('flows.create');
    Route::post('/fluxos', [DmFlowController::class, 'store'])->name('flows.store');
    Route::get('/fluxos/{flow}', [DmFlowController::class, 'edit'])->name('flows.edit');
    Route::put('/fluxos/{flow}', [DmFlowController::class, 'update'])->name('flows.update');
    Route::post('/fluxos/{flow}/alternar', [DmFlowController::class, 'toggle'])->name('flows.toggle');
    Route::delete('/fluxos/{flow}', [DmFlowController::class, 'destroy'])->name('flows.destroy');
});
