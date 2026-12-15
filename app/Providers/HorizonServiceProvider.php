<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\User\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap Horizon and mail its long-wait notifications to the configured address, if any.
     */
    public function boot(): void
    {
        parent::boot();

        $notificationEmail = config('horizon.notification_email');

        if (\is_string($notificationEmail) && $notificationEmail !== '') {
            Horizon::routeMailNotificationsTo($notificationEmail);
        }
    }

    /**
     * Let into the dashboard, outside the local environment, the signed-in users whose email is in
     * `horizon.allowed_emails`. The list is independent of the admin panel's roles and permissions.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', static function (?User $user = null): bool {
            if (! $user instanceof User) {
                return false;
            }

            $allowedEmails = array_map(
                Str::lower(...),
                array_filter(config()->array('horizon.allowed_emails'), \is_string(...)),
            );

            return \in_array(Str::lower($user->email), $allowedEmails, true);
        });
    }
}
