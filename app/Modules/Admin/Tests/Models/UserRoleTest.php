<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;

/**
 * Save attributes the way unfiltered request input would.
 *
 * @param  array<string, mixed>  $attributes
 */
function updateUserWithInput(User $user, array $attributes): void
{
    $user->update($attributes);
}

it('does not assign roles or permissions through mass assignment', function (): void {
    $this->seed(AdminAuthorizationSeeder::class);

    $user = createUser();

    foreach ([
        'role' => AdminRole::Admin->value,
        'roles' => [AdminRole::Admin->value],
        'permissions' => [AdminPermission::AdminAccess->value],
    ] as $attribute => $value) {
        expect(fn () => updateUserWithInput($user, [$attribute => $value]))
            ->toThrow(MassAssignmentException::class);
    }

    $user->refresh();

    expect($user->getRoleNames())->toBeEmpty()
        ->and($user->getPermissionNames())->toBeEmpty()
        ->and(array_intersect(['role', 'roles', 'permissions'], array_keys($user->getAttributes())))
        ->toBeEmpty();
});
