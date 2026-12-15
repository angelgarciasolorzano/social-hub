<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\User\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use LogicException;
use Tests\TestCase;

final class AdminFilamentTestContext
{
    public static function configure(TestCase $testCase): void
    {
        $testCase->seed(AdminAuthorizationSeeder::class);

        Filament::setCurrentPanel('admin');
    }

    /**
     * The admin panel, which the application always registers.
     */
    public static function adminPanel(): Panel
    {
        $panel = Filament::getPanel('admin');

        throw_unless($panel instanceof Panel, LogicException::class, 'The admin panel is not registered.');

        return $panel;
    }

    /**
     * Creates a user holding the given Admin roles and authenticates it on the admin guard.
     */
    public static function actingAsAdminWithRoles(TestCase $testCase, AdminRole ...$adminRoles): User
    {
        $user = createUser();

        $user->assignRole(array_map(
            static fn (AdminRole $adminRole): string => $adminRole->value,
            $adminRoles,
        ));

        $testCase->actingAs($user, 'admin');

        return $user;
    }

    /**
     * An administrator who may create, edit, duplicate and delete roles.
     */
    public static function actingAsRolesManager(TestCase $testCase): User
    {
        return self::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminRolesManager);
    }

    /**
     * An administrator who may read roles, plus the given roles.
     */
    public static function actingAsRolesReader(TestCase $testCase, AdminRole ...$adminRoles): User
    {
        return self::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminRolesReader, ...$adminRoles);
    }
}
