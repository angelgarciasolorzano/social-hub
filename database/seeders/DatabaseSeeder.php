<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\ActivityLog\Database\Seeders\ActivityLogSeeder;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Database\Seeders\AdminCustomRoleSeeder;
use App\Modules\Admin\Database\Seeders\AdminUserSeeder;
use App\Modules\Announcement\Database\Seeders\AnnouncementSeeder;
use App\Modules\Auth\Database\Seeders\TrustedDeviceSeeder;
use App\Modules\Comment\Database\Seeders\CommentSeeder;
use App\Modules\Friendship\Database\Seeders\FriendshipSeeder;
use App\Modules\Like\Database\Seeders\LikeSeeder;
use App\Modules\Post\Database\Seeders\PostSeeder;
use App\Modules\User\Database\Seeders\AccountStatusSeeder;
use App\Modules\User\Database\Seeders\UserSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            AdminAuthorizationSeeder::class,
            AdminUserSeeder::class,
            AdminCustomRoleSeeder::class,
            TrustedDeviceSeeder::class,
            AccountStatusSeeder::class,
            FriendshipSeeder::class,
            AnnouncementSeeder::class,
            PostSeeder::class,
            CommentSeeder::class,
            LikeSeeder::class,
            ActivityLogSeeder::class,
        ]);
    }
}
