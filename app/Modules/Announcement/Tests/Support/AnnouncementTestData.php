<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Tests\Support;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Announcement\Database\Factories\AnnouncementDismissalFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementReviewFactory;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;

final class AnnouncementTestData
{
    /**
     * The announcement factory, typed for static analysis.
     */
    public static function factory(): AnnouncementFactory
    {
        /** @var AnnouncementFactory $factory */
        $factory = Announcement::factory();

        return $factory;
    }

    /**
     * The review factory, typed for static analysis.
     */
    public static function reviewFactory(): AnnouncementReviewFactory
    {
        /** @var AnnouncementReviewFactory $factory */
        $factory = AnnouncementReview::factory();

        return $factory;
    }

    /**
     * An announcement in review, created by the author, with a submission attributed to the submitter.
     */
    public static function inReviewSubmittedBy(User $author, User $submitter): Announcement
    {
        $announcement = self::factory()
            ->withStatus(AnnouncementStatus::InReview)
            ->createdBy($author)
            ->createOne();

        $announcement->reviews()->create([
            'action' => AnnouncementReviewAction::Submitted,
            'reviewed_by' => $submitter->id,
        ]);

        return $announcement;
    }

    /**
     * Record that the announcement was sent for review at the given moment.
     */
    public static function recordSubmission(
        Announcement $announcement,
        CarbonImmutable $submittedAt,
        AnnouncementReviewAction $announcementReviewAction = AnnouncementReviewAction::Submitted,
    ): AnnouncementReview {
        return self::reviewFactory()
            ->for($announcement)
            ->createOne(['action' => $announcementReviewAction, 'created_at' => $submittedAt]);
    }

    /**
     * Record that the user closed the announcement at the given moment.
     */
    public static function recordDismissal(Announcement $announcement, User $user, CarbonImmutable $closedAt): void
    {
        /** @var AnnouncementDismissalFactory $announcementDismissalFactory */
        $announcementDismissalFactory = AnnouncementDismissal::factory();

        $announcementDismissalFactory->for($announcement)->for($user)->createOne(['created_at' => $closedAt]);
    }

    /**
     * The audit rows of the given admin event, oldest first.
     *
     * @return list<ActivityLog>
     */
    public static function adminActivities(ActivityLogAdminEvent $activityLogAdminEvent): array
    {
        return array_values(ActivityLog::query()
            ->where('event', $activityLogAdminEvent->value)
            ->oldest('id')
            ->get()
            ->all());
    }
}
