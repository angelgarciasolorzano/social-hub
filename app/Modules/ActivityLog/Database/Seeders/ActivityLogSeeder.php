<?php

declare(strict_types=1);

namespace App\Modules\ActivityLog\Database\Seeders;

use App\Modules\ActivityLog\Contracts\ActivityLogEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAuthEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogContentEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogFriendshipEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogLikeEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogTrustedDeviceEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Models\Role;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Comment\Enums\CommentType;
use App\Modules\Comment\Models\Comment;
use App\Modules\Friendship\Models\Friendship;
use App\Modules\Like\Models\Like;
use App\Modules\Post\Models\Post;
use App\Modules\User\Database\Seeders\UserSeeder;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\AccountStatusChange;
use App\Modules\User\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Seeding\SkewedRandom;
use App\Support\Seeding\WeightedRandom;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Builds activity from the data the other seeders created, so every record points to
 * something real (announcements included). Dates are spread over the last days because the content seeders
 * create everything at seeding time. It does nothing when activity already exists.
 */
class ActivityLogSeeder extends Seeder
{
    private const int SPREAD_DAYS = 60;

    private const int ROWS_PER_INSERT = 1000;

    private const int RECORDS_PER_CHUNK = 500;

    private const int MAX_LOGINS_PER_USER = 20;

    private const float LOGINS_SKEW = 2.0;

    private const int USER_AGENT_MAX_LENGTH = 512;

    private const int MIN_ROLE_PERMISSION_CHANGES = 3;

    private const int MAX_ROLE_PERMISSION_CHANGES = 8;

    /**
     * Plausible sets of attribute names for a seeded announcement edit.
     *
     * @var list<list<string>>
     */
    private const array ANNOUNCEMENT_CHANGED_ATTRIBUTES = [
        ['body'],
        ['title'],
        ['title', 'body'],
        ['ends_at'],
        ['button_label', 'button_url'],
        ['display'],
    ];

    /**
     * @var list<array<string, string|int|null>>
     */
    private array $pendingRows = [];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (ActivityLog::query()->exists()) {
            return;
        }

        $this->seedPostActivity();
        $this->seedCommentActivity();
        $this->seedLikeActivity();
        $this->seedFriendshipActivity();
        $this->seedTrustedDeviceActivity();
        $this->seedAuthActivity();
        $this->seedAdminActivity();
        $this->seedAccountStatusActivity();
        $this->seedAnnouncementActivity();
        $this->seedAnnouncementReviewActivity();

        $this->flush();
    }

    private function seedPostActivity(): void
    {
        Post::query()->select(['id', 'user_id'])->chunkById(self::RECORDS_PER_CHUNK, function (Collection $posts): void {
            foreach ($posts as $post) {
                $this->queue(ActivityLogContentEvent::PostCreated, $post->user_id, Post::MORPH_NAME, $post->id, $this->randomPastDate(), web: true);
            }
        });
    }

    /**
     * A comment on a post or a reply, then its edit and its deletion when the seeded comment has them.
     */
    private function seedCommentActivity(): void
    {
        Comment::withTrashed()
            ->select(['id', 'user_id', 'commentable_type', 'commentable_id', 'edited_at', 'deleted_at'])
            ->chunkById(self::RECORDS_PER_CHUNK, function (Collection $comments): void {
                foreach ($comments as $comment) {
                    $createdAt = $this->randomPastDate();
                    $isReply = $comment->commentable_type === CommentType::COMMENT;

                    $this->queue(
                        $isReply ? ActivityLogContentEvent::CommentReplied : ActivityLogContentEvent::CommentCreated,
                        $comment->user_id,
                        Comment::MORPH_NAME,
                        $comment->id,
                        $createdAt,
                        $isReply
                            ? ['thread_comment_id' => $comment->commentable_id, 'replied_to_comment_id' => $comment->commentable_id]
                            : ['post_id' => $comment->commentable_id],
                        web: true,
                    );

                    if ($comment->edited_at !== null) {
                        $this->queue(ActivityLogContentEvent::CommentUpdated, $comment->user_id, Comment::MORPH_NAME, $comment->id, $this->dateAfter($createdAt), web: true);
                    }

                    if ($comment->trashed()) {
                        $this->queue(ActivityLogContentEvent::CommentDeleted, $comment->user_id, Comment::MORPH_NAME, $comment->id, $this->dateAfter($createdAt), ['permanently' => false], web: true);
                    }
                }
            });
    }

    private function seedLikeActivity(): void
    {
        Like::query()->select(['id', 'user_id', 'likeable_type', 'likeable_id'])->chunkById(self::RECORDS_PER_CHUNK, function (Collection $likes): void {
            foreach ($likes as $like) {
                $this->queue(ActivityLogLikeEvent::Added, $like->user_id, $like->likeable_type, $like->likeable_id, $this->randomPastDate(), web: true);
            }
        });
    }

    /**
     * Each seeded friendship was sent by its requester when it was created and, once accepted,
     * accepted by its receiver at `accepted_at`; the friendship is kept by id, never as the subject.
     */
    private function seedFriendshipActivity(): void
    {
        Friendship::query()
            ->select(['id', 'requester_id', 'receiver_id', 'accepted_at', 'created_at'])
            ->chunkById(self::RECORDS_PER_CHUNK, function (Collection $friendships): void {
                foreach ($friendships as $friendship) {
                    $this->queue(ActivityLogFriendshipEvent::RequestSent, $friendship->requester_id, null, null, $friendship->created_at ?? $this->randomPastDate(), [
                        'friendship_id' => $friendship->id,
                        'target_user_id' => $friendship->receiver_id,
                    ], web: true);

                    if ($friendship->accepted_at !== null) {
                        $this->queue(ActivityLogFriendshipEvent::RequestAccepted, $friendship->receiver_id, null, null, $friendship->accepted_at, [
                            'friendship_id' => $friendship->id,
                            'target_user_id' => $friendship->requester_id,
                        ], web: true);
                    }
                }
            });
    }

    /**
     * Mirror every seeded trusted device event with its own date, IP and user agent.
     */
    private function seedTrustedDeviceActivity(): void
    {
        TrustedDeviceEvent::query()->whereNotNull('user_id')->chunkById(self::RECORDS_PER_CHUNK, function (Collection $trustedDeviceEvents): void {
            foreach ($trustedDeviceEvents as $trustedDeviceEvent) {
                $this->pendingRows[] = $this->row(
                    ActivityLogTrustedDeviceEvent::from('trusted_devices.'.$trustedDeviceEvent->action->value),
                    $trustedDeviceEvent->user_id,
                    TrustedDeviceEvent::MORPH_NAME,
                    $trustedDeviceEvent->id,
                    $trustedDeviceEvent->created_at ?? $this->randomPastDate(),
                    [
                        'ip' => $trustedDeviceEvent->ip,
                        'user_agent' => $trustedDeviceEvent->user_agent === null ? null : mb_substr($trustedDeviceEvent->user_agent, 0, self::USER_AGENT_MAX_LENGTH),
                    ],
                );

                $this->flushWhenFull();
            }
        });
    }

    /**
     * Logins and logouts, a few failed attempts, occasional password changes and the
     * confirmation of two-factor authentication for the users who have it.
     */
    private function seedAuthActivity(): void
    {
        User::query()->select(['id', 'two_factor_confirmed_at'])->chunkById(self::RECORDS_PER_CHUNK, function (Collection $users): void {
            foreach ($users as $user) {
                $loginCount = SkewedRandom::count(0, self::MAX_LOGINS_PER_USER, self::LOGINS_SKEW);

                for ($i = 0; $i < $loginCount; $i++) {
                    $loggedInAt = $this->randomPastDate();
                    $this->queue(ActivityLogAuthEvent::UserLoggedIn, $user->id, User::MORPH_NAME, $user->id, $loggedInAt, ['guard' => 'web'], web: true);

                    if (WeightedRandom::chance(60)) {
                        $this->queue(ActivityLogAuthEvent::UserLoggedOut, $user->id, User::MORPH_NAME, $user->id, $this->dateAfter($loggedInAt), ['guard' => 'web'], web: true);
                    }
                }

                if (WeightedRandom::chance(15)) {
                    foreach (range(1, random_int(1, 3)) as $attempt) {
                        $this->queue(ActivityLogAuthEvent::LoginFailed, null, User::MORPH_NAME, $user->id, $this->randomPastDate(), ['guard' => 'web'], web: true);
                    }
                }

                if (WeightedRandom::chance(10)) {
                    $this->queue(ActivityLogAuthEvent::PasswordUpdated, $user->id, User::MORPH_NAME, $user->id, $this->randomPastDate(), web: true);
                }

                if ($user->two_factor_confirmed_at !== null) {
                    $this->queue(ActivityLogAuthEvent::TwoFactorConfirmed, $user->id, User::MORPH_NAME, $user->id, $this->randomPastDate(), web: true);
                }
            }
        });
    }

    /**
     * Angel bootstraps the panel, creates the custom roles from the panel and then grants every other
     * administrator their roles; a custom role is always granted after it was created.
     */
    private function seedAdminActivity(): void
    {
        $bootstrapAdmin = User::query()->where('email', UserSeeder::TEST_USER_EMAIL)->first();

        if (! $bootstrapAdmin instanceof User || ! $bootstrapAdmin->hasRole(AdminRole::Admin->value, 'admin')) {
            return;
        }

        $bootstrappedAt = CarbonImmutable::now()->subDays(self::SPREAD_DAYS);

        $this->queue(ActivityLogAdminEvent::AdminBootstrapped, $bootstrapAdmin->id, User::MORPH_NAME, $bootstrapAdmin->id, $bootstrappedAt, [
            'roles' => $this->roleNames($bootstrapAdmin),
        ]);

        $customRoleCreatedAt = $this->seedCustomRoleActivity($bootstrapAdmin, $bootstrappedAt);

        User::query()
            ->role(AdminRole::Admin->value, 'admin')
            ->whereKeyNot($bootstrapAdmin->id)
            ->with('roles')
            ->each(function (User $user) use ($bootstrapAdmin, $bootstrappedAt, $customRoleCreatedAt): void {
                foreach ($this->roleNames($user) as $roleName) {
                    $grantedAfter = $customRoleCreatedAt[$roleName] ?? $bootstrappedAt;

                    $this->queue(ActivityLogAdminEvent::RoleGranted, $bootstrapAdmin->id, User::MORPH_NAME, $user->id, $this->dateAfter($grantedAfter), ['role' => $roleName]);
                }
            });

        $this->seedRolePermissionActivity($bootstrapAdmin, $bootstrappedAt);
    }

    /**
     * Angel creates each custom role from the panel after bootstrapping it, with the permissions the role
     * holds. Returns when each one was created, keyed by its stored name.
     *
     * @return array<string, CarbonImmutable>
     */
    private function seedCustomRoleActivity(User $user, CarbonImmutable $bootstrappedAt): array
    {
        $createdAtByRoleName = [];

        foreach (Role::query()->where('guard_name', 'admin')->where('is_system', false)->with('permissions')->orderBy('id')->get() as $role) {
            $roleId = $role->getKey();

            if (! \is_int($roleId)) {
                continue;
            }

            $createdAt = $this->dateAfter($bootstrappedAt);
            $permissionNames = $role->permissions->pluck('name')->all();

            $this->queue(ActivityLogAdminEvent::RoleCreated, $user->id, AppServiceProvider::ROLE_MORPH_NAME, $roleId, $createdAt, [
                'role' => $role->name,
                'permissions' => array_values(array_map(
                    static fn (AdminPermission $adminPermission): string => $adminPermission->value,
                    array_filter(
                        AdminPermission::cases(),
                        static fn (AdminPermission $adminPermission): bool => \in_array($adminPermission->value, $permissionNames, true),
                    ),
                )),
            ], web: true);

            $createdAtByRoleName[$role->name] = $createdAt;
        }

        return $createdAtByRoleName;
    }

    /**
     * A few permissions Angel took away from a role from the panel and later gave back, so the roles'
     * history has entries while every role still ends with its seeded permissions.
     */
    private function seedRolePermissionActivity(User $user, CarbonImmutable $bootstrappedAt): void
    {
        $rolePermissions = [];

        foreach (Role::query()->where('guard_name', 'admin')->with('permissions')->get() as $role) {
            $roleId = $role->getKey();

            if (! \is_int($roleId) || ! AdminRole::tryFrom($role->name) instanceof AdminRole || $role->isLocked()) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                if (AdminPermission::tryFrom($permission->name) instanceof AdminPermission) {
                    $rolePermissions[] = ['roleId' => $roleId, 'role' => $role->name, 'permission' => $permission->name];
                }
            }
        }

        shuffle($rolePermissions);

        $changes = \array_slice($rolePermissions, 0, random_int(self::MIN_ROLE_PERMISSION_CHANGES, self::MAX_ROLE_PERMISSION_CHANGES));

        foreach ($changes as $change) {
            $properties = ['role' => $change['role'], 'permission' => $change['permission']];
            $revokedAt = $this->dateAfter($bootstrappedAt->addDays(random_int(1, self::SPREAD_DAYS - 2)));

            $this->queue(ActivityLogAdminEvent::RolePermissionRevoked, $user->id, AppServiceProvider::ROLE_MORPH_NAME, $change['roleId'], $revokedAt, $properties);
            $this->queue(ActivityLogAdminEvent::RolePermissionGranted, $user->id, AppServiceProvider::ROLE_MORPH_NAME, $change['roleId'], $this->dateAfter($revokedAt), $properties);
        }
    }

    /**
     * Mirror every seeded suspension and reactivation with its own date, as made from the
     * admin panel. Only the target user's id is stored, never the reason.
     */
    private function seedAccountStatusActivity(): void
    {
        AccountStatusChange::query()->chunkById(self::RECORDS_PER_CHUNK, function (Collection $accountStatusChanges): void {
            foreach ($accountStatusChanges as $accountStatusChange) {
                $this->queue(
                    $accountStatusChange->status === AccountStatus::Suspended
                        ? ActivityLogAdminEvent::AccountSuspended
                        : ActivityLogAdminEvent::AccountReactivated,
                    $accountStatusChange->changed_by,
                    AccountStatusChange::MORPH_NAME,
                    $accountStatusChange->id,
                    $accountStatusChange->created_at ?? $this->randomPastDate(),
                    ['target_user_id' => $accountStatusChange->user_id],
                    web: true,
                );
            }
        });
    }

    /**
     * Derive the audit of every seeded announcement from its own dates, as AnnouncementService records it:
     * a copy (same title and body as an earlier announcement) is duplicated, any other one created; one whose
     * `ends_at` equals `updated_at` was unpublished, and one saved after being created was updated. The author
     * is the causer and the title or body is never stored.
     */
    private function seedAnnouncementActivity(): void
    {
        $sourceIdsByContent = [];

        Announcement::query()
            ->select(['id', 'source_locale', 'title', 'body', 'created_by', 'ends_at', 'created_at', 'updated_at'])
            ->oldest()
            ->orderBy('id')
            ->each(function (Announcement $announcement) use (&$sourceIdsByContent): void {
                $createdAt = $announcement->created_at ?? $this->randomPastDate();
                $updatedAt = $announcement->updated_at ?? $createdAt;
                $contentKey = hash('xxh128', $announcement->title."\0".$announcement->body);
                $sourceId = $sourceIdsByContent[$contentKey] ?? null;

                $this->queue(
                    $sourceId === null ? ActivityLogAdminEvent::AnnouncementCreated : ActivityLogAdminEvent::AnnouncementDuplicated,
                    $announcement->created_by,
                    Announcement::MORPH_NAME,
                    $announcement->id,
                    $createdAt,
                    $sourceId === null ? [] : ['source_announcement_id' => $sourceId],
                    web: true,
                );

                $sourceIdsByContent[$contentKey] ??= $announcement->id;

                if ($announcement->ends_at !== null && $announcement->ends_at->equalTo($updatedAt)) {
                    $this->queue(ActivityLogAdminEvent::AnnouncementUnpublished, $announcement->created_by, Announcement::MORPH_NAME, $announcement->id, $updatedAt, web: true);
                } elseif ($updatedAt->isAfter($createdAt)) {
                    $this->queue(ActivityLogAdminEvent::AnnouncementUpdated, $announcement->created_by, Announcement::MORPH_NAME, $announcement->id, $updatedAt, [
                        'changed_attributes' => self::ANNOUNCEMENT_CHANGED_ATTRIBUTES[array_rand(self::ANNOUNCEMENT_CHANGED_ATTRIBUTES)],
                    ], web: true);
                }
            });
    }

    /**
     * Mirror every seeded review action without storing announcement content or comments.
     */
    private function seedAnnouncementReviewActivity(): void
    {
        AnnouncementReview::query()
            ->select(['id', 'announcement_id', 'action', 'reviewed_by', 'created_at'])
            ->chunkById(self::RECORDS_PER_CHUNK, function (Collection $announcementReviews): void {
                foreach ($announcementReviews as $announcementReview) {
                    $activityLogEvent = match ($announcementReview->action) {
                        AnnouncementReviewAction::Submitted,
                        AnnouncementReviewAction::Resubmitted => ActivityLogAdminEvent::AnnouncementSubmitted,
                        AnnouncementReviewAction::Approved => ActivityLogAdminEvent::AnnouncementApproved,
                        AnnouncementReviewAction::Rejected => ActivityLogAdminEvent::AnnouncementRejected,
                    };

                    $this->queue(
                        $activityLogEvent,
                        $announcementReview->reviewed_by,
                        Announcement::MORPH_NAME,
                        $announcementReview->announcement_id,
                        $announcementReview->created_at ?? $this->randomPastDate(),
                        ['announcement_review_id' => $announcementReview->id],
                        web: true,
                    );
                }
            });
    }

    /**
     * @return list<string>
     */
    private function roleNames(User $user): array
    {
        return array_values(array_filter($user->getRoleNames()->all(), \is_string(...)));
    }

    /**
     * Queue one activity, adding a fake IP and user agent when it came from the web.
     *
     * @param  array<string, string|int|bool|list<string>|null>  $properties
     */
    private function queue(
        ActivityLogEvent $activityLogEvent,
        ?int $causerId,
        ?string $subjectType,
        ?int $subjectId,
        CarbonImmutable $createdAt,
        array $properties = [],
        bool $web = false,
    ): void {
        if ($web) {
            $properties += ['ip' => fake()->ipv4(), 'user_agent' => fake()->userAgent()];
        }

        $this->pendingRows[] = $this->row($activityLogEvent, $causerId, $subjectType, $subjectId, $createdAt, $properties);

        $this->flushWhenFull();
    }

    /**
     * @param  array<string, string|int|bool|list<string>|null>  $properties
     * @return array<string, string|int|null>
     */
    private function row(
        ActivityLogEvent $activityLogEvent,
        ?int $causerId,
        ?string $subjectType,
        ?int $subjectId,
        CarbonImmutable $createdAt,
        array $properties,
    ): array {
        return [
            'log_name' => $activityLogEvent->logName()->value,
            'description' => $activityLogEvent->eventName(),
            'event' => $activityLogEvent->eventName(),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'causer_type' => $causerId === null ? null : User::MORPH_NAME,
            'causer_id' => $causerId,
            'attribute_changes' => null,
            'properties' => json_encode($properties, JSON_THROW_ON_ERROR),
            'created_at' => $createdAt->toDateTimeString(),
            'updated_at' => $createdAt->toDateTimeString(),
        ];
    }

    private function flushWhenFull(): void
    {
        if (\count($this->pendingRows) >= self::ROWS_PER_INSERT) {
            $this->flush();
        }
    }

    private function flush(): void
    {
        if ($this->pendingRows === []) {
            return;
        }

        ActivityLog::query()->insert($this->pendingRows);

        $this->pendingRows = [];
    }

    private function randomPastDate(): CarbonImmutable
    {
        return CarbonImmutable::now()->subMinutes(random_int(0, self::SPREAD_DAYS * 24 * 60));
    }

    /**
     * A moment after the given date that is never in the future.
     */
    private function dateAfter(CarbonImmutable $date): CarbonImmutable
    {
        $latest = CarbonImmutable::now();
        $candidate = $date->addMinutes(random_int(1, 3 * 24 * 60));

        return $candidate->greaterThan($latest) ? $latest : $candidate;
    }
}
