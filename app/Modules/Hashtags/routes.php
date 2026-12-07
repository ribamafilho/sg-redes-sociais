<?php

use App\Modules\Hashtags\Http\Controllers\HashtagController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('hashtags')->name('hashtags.')->group(function () {
    Route::get('/', [HashtagController::class, 'index'])->name('index');
    Route::post('/', [HashtagController::class, 'store'])->name('store');
    Route::delete('/{hashtag}', [HashtagController::class, 'destroy'])->name('destroy');
});
