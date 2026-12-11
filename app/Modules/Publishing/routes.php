<?php

use App\Modules\Publishing\Http\Controllers\MentionListController;
use App\Modules\Publishing\Http\Controllers\PublicationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('publicacoes')->name('publications.')->group(function () {
    Route::get('/', [PublicationController::class, 'index'])->name('index');
    Route::get('/nova', [PublicationController::class, 'create'])->name('create');
    Route::get('/locais', [PublicationController::class, 'locations'])->name('locations');
    Route::post('/', [PublicationController::class, 'store'])->name('store');
    Route::post('/envio', [PublicationController::class, 'uploadChunk'])->name('upload');
    Route::get('/{publication}/editar', [PublicationController::class, 'edit'])->name('edit');
    Route::put('/{publication}', [PublicationController::class, 'update'])->name('update');
    Route::post('/{publication}/cancelar', [PublicationController::class, 'cancel'])->name('cancel');
    Route::post('/{publication}/tentar-de-novo', [PublicationController::class, 'retry'])->name('retry');
    Route::delete('/{publication}', [PublicationController::class, 'destroy'])->name('destroy');

    Route::get('/listas', [MentionListController::class, 'index'])->name('lists.index');
    Route::post('/listas', [MentionListController::class, 'store'])->name('lists.store');
    Route::get('/listas/{list}/editar', [MentionListController::class, 'edit'])->name('lists.edit');
    Route::put('/listas/{list}', [MentionListController::class, 'update'])->name('lists.update');
    Route::delete('/listas/{list}', [MentionListController::class, 'destroy'])->name('lists.destroy');
});
