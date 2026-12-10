<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Context;

/**
 * Add the authenticated user's id and the guard that authenticated them (`web` for the application,
 * `admin` for the panel) to the context, so the logs and the jobs queued afterwards carry them.
 * Guests never trigger the event, so they leave no `user_id`.
 */
class AddAuthenticatedUserToContext
{
    public function handle(Authenticated $authenticated): void
    {
        Context::add('user_id', $authenticated->user->getAuthIdentifier());
        Context::add('guard', $authenticated->guard);
    }
}
