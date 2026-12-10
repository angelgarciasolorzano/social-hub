<?php

declare(strict_types=1);

use App\Modules\Auth\Modules\TrustedDevice\Controllers\TrustedDeviceController;
use Illuminate\Support\Facades\Route;

Route::prefix('user')->name('user.')->group(function (): void {
    Route::controller(TrustedDeviceController::class)
        ->prefix('trusted-devices')
        ->name('trusted-devices.')
        ->group(function (): void {
            Route::post('', [TrustedDeviceController::class, 'store'])
                ->middleware('throttle:two-factor-code')
                ->name('store');

            Route::patch('{trustedDevice}', [TrustedDeviceController::class, 'update'])
                ->name('update');

            Route::post('{trustedDevice}/renew', [TrustedDeviceController::class, 'renew'])
                ->middleware('throttle:two-factor-code')
                ->name('renew');

            Route::post('{trustedDevice}/reactivate', [TrustedDeviceController::class, 'reactivate'])
                ->withTrashed()
                ->middleware('throttle:two-factor-code')
                ->name('reactivate');

            Route::delete('{trustedDevice}', [TrustedDeviceController::class, 'destroy'])
                ->name('destroy');

            Route::delete('{trustedDevice}/force', [TrustedDeviceController::class, 'forceDestroy'])
                ->withTrashed()
                ->name('force-destroy');

            Route::delete('', [TrustedDeviceController::class, 'destroyAll'])
                ->name('destroy-all');
        });
});
