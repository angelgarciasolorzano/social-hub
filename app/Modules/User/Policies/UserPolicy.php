<?php

declare(strict_types=1);

namespace App\Modules\User\Policies;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\User\Models\User;

final class UserPolicy
{
    public function viewAny(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminUsersViewAny->value);
    }

    public function view(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminUsersView->value);
    }

    /**
     * Suspend another active account; an administrator never suspends their own.
     */
    public function suspend(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminUsersSuspend->value)
            && $authenticatedUser->isNot($user)
            && ! $user->isSuspended();
    }

    /**
     * Reactivate a suspended account.
     */
    public function reactivate(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminUsersReactivate->value)
            && $user->isSuspended();
    }

    /**
     * Assign and remove Admin roles at all, before a user is chosen (adding users to a role, removing it
     * from a selection); each user is then checked with `manageRoles()`.
     */
    public function manageAnyRoles(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminUsersRoles->value);
    }

    /**
     * Assign and remove the Admin roles of another user; an administrator never changes their own
     * roles from the panel.
     */
    public function manageRoles(User $authenticatedUser, User $user): bool
    {
        return $this->manageAnyRoles($authenticatedUser) && $authenticatedUser->isNot($user);
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }

    public function restore(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }
}
