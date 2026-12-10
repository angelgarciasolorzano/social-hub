<?php

declare(strict_types=1);

use App\Modules\Auth\Modules\Password\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

Route::controller(PasswordController::class)->prefix('setting')->middleware('verified')->name('setting.')->group(function (): void {
    Route::put('password', 'update')->middleware('throttle:6,1')->name('password.update');
});
