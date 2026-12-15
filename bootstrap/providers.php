<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Providers\ActivityLogServiceProvider;
use App\Modules\Admin\Providers\AdminPanelProvider;
use App\Modules\Admin\Providers\AdminServiceProvider;
use App\Modules\Announcement\Providers\AnnouncementServiceProvider;
use App\Modules\Auth\Providers\AuthServiceProvider;
use App\Modules\Comment\Providers\CommentServiceProvider;
use App\Modules\Friendship\Providers\FriendshipServiceProvider;
use App\Modules\Home\Providers\HomeServiceProvider;
use App\Modules\Like\Providers\LikeServiceProvider;
use App\Modules\Notification\Providers\NotificationServiceProvider;
use App\Modules\Post\Providers\PostServiceProvider;
use App\Modules\User\Providers\UserServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    AuthServiceProvider::class,
    AdminServiceProvider::class,
    AdminPanelProvider::class,
    HomeServiceProvider::class,
    UserServiceProvider::class,
    PostServiceProvider::class,
    CommentServiceProvider::class,
    LikeServiceProvider::class,
    NotificationServiceProvider::class,
    AnnouncementServiceProvider::class,
    ActivityLogServiceProvider::class,
    FriendshipServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
];
