<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CronController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/painel');

// Páginas públicas exigidas pela Meta no cadastro do app.
Route::view('/privacidade', 'legal.privacidade')->name('legal.privacy');
Route::view('/exclusao-de-dados', 'legal.exclusao')->name('legal.data-deletion');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Chamado pelo cron da hospedagem. Protegido pelo cabeçalho X-Cron-Auth.
Route::match(['get', 'post'], '/cron', CronController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:10,1')
    ->name('cron');
