<?php

use App\Modules\Accounts\Http\Controllers\MetaConnectController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('contas')->name('accounts.')->group(function () {
    Route::get('/', [MetaConnectController::class, 'index'])->name('index');
    Route::post('/conectar', [MetaConnectController::class, 'redirect'])->name('connect');
    Route::get('/callback', [MetaConnectController::class, 'callback'])->name('callback');
    Route::delete('/{account}', [MetaConnectController::class, 'destroy'])->name('destroy');
});
