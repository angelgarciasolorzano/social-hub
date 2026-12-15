<?php

declare(strict_types=1);

namespace App\Modules\User\Controllers;

use App\Modules\Auth\Modules\TrustedDevice\Controllers\TrustedDeviceIndexController;
use App\Modules\User\Modules\TwoFactor\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::prefix('setting')->name('setting.security.')->group(function (): void {
    Route::controller(TwoFactorController::class)
        ->prefix('two-factor-authentication')
        ->name('two-factor-authentication.')
        ->group(function (): void {
            Route::get('', 'index')->name('index');

            Route::delete('', 'destroy')
                ->middleware('throttle:two-factor-code')
                ->name('destroy');

            Route::post('regenerate-recovery-codes', 'storeRecoveryCodes')->name('store-recovery-codes');
        });

    Route::get('trusted-devices', TrustedDeviceIndexController::class)
        ->name('trusted-devices.index');
});
