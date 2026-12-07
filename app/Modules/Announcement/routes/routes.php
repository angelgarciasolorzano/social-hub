<?php

declare(strict_types=1);

use App\Modules\Announcement\Controllers\AnnouncementClickController;
use App\Modules\Announcement\Controllers\AnnouncementDismissalController;
use Illuminate\Support\Facades\Route;

Route::controller(AnnouncementDismissalController::class)
    ->prefix('announcements')
    ->name('announcements.')
    ->group(function (): void {
        Route::post('{announcement}/dismiss', [AnnouncementDismissalController::class, 'dismiss'])
            ->middleware(['auth', 'throttle:20,1,announcements.dismiss'])
            ->name('dismiss');
    });

Route::controller(AnnouncementClickController::class)
    ->prefix('announcements')
    ->name('announcements.')
    ->group(function (): void {
        Route::post('{announcement}/click', [AnnouncementClickController::class, 'click'])
            ->middleware(['auth', 'throttle:20,1,announcements.click'])
            ->name('click');
    });
