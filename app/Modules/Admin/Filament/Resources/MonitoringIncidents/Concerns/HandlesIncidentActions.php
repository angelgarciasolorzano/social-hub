<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Concerns;

use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Runs a change of an incident as the signed-in administrator and says how it ended.
 */
trait HandlesIncidentActions
{
    /**
     * Returns whether the incident changed; false also when the administrator may not change it.
     *
     * @param  Closure(User): bool  $change
     * @param  'acknowledge'|'resolve'  $textGroup  the group of texts with the `done` and `unchanged` messages
     */
    private static function handleIncident(Closure $change, string $textGroup): bool
    {
        $authenticatedUser = Filament::auth()->user();

        try {
            throw_unless($authenticatedUser instanceof User, AuthorizationException::class);
            $hasChanged = $change($authenticatedUser);
        } catch (AuthorizationException) {
            Notification::make()
                ->title(TranslatedText::of('admin/monitoring.incidents.not_allowed'))
                ->danger()
                ->send();

            return false;
        }

        $notification = Notification::make()
            ->title(TranslatedText::of("admin/monitoring.incidents.{$textGroup}.".($hasChanged ? 'done' : 'unchanged')));

        ($hasChanged ? $notification->success() : $notification->warning())->send();

        return $hasChanged;
    }
}
