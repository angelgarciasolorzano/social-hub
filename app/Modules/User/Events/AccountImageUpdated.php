<?php

declare(strict_types=1);

namespace App\Modules\User\Events;

use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;

/**
 * Dispatched after a user replaces their profile picture or cover image.
 */
final readonly class AccountImageUpdated
{
    public function __construct(
        public User $user,
        public UserImageType $userImageType,
    ) {}
}
