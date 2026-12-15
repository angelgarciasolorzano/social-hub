<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Announcement\Data\AnnouncementData;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Creates, changes, unpublishes, duplicates and deletes announcements, auditing each change in the
 * admin activity log without its title or body. Authorization belongs to AnnouncementPolicy and is
 * applied by the caller.
 */
final readonly class AnnouncementService
{
    /**
     * The attributes whose change sends a reviewed announcement back to review: a new or edited translation changes
     * the JSON of its text, so it counts as well.
     *
     * @var list<string>
     */
    private const array CONTENT_ATTRIBUTES = [
        'source_locale',
        'title',
        'body',
        'type',
        'category',
        'audience',
        'display',
        'button_label',
        'button_url',
    ];

    public function __construct(
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * Create an announcement authored by the given administrator.
     */
    public function create(AnnouncementData $announcementData, User $user): Announcement
    {
        return DB::transaction(function () use ($announcementData, $user): Announcement {
            $announcement = Announcement::query()->create([
                ...$announcementData->toModelAttributes(),
                'created_by' => $user->id,
            ]);

            $this->activityLogger->record(ActivityLogAdminEvent::AnnouncementCreated, $announcement, $user);

            return $announcement;
        });
    }

    /**
     * Submit a draft or rejected announcement for review and record who submitted it.
     */
    public function submitForReview(Announcement $announcement, User $user): Announcement
    {
        return DB::transaction(function () use ($announcement, $user): Announcement {
            $lockedAnnouncement = Announcement::query()
                ->lockForUpdate()
                ->whereKey($announcement->getKey())
                ->firstOrFail();

            $reviewAction = match ($lockedAnnouncement->status) {
                AnnouncementStatus::Draft => AnnouncementReviewAction::Submitted,
                AnnouncementStatus::Rejected => AnnouncementReviewAction::Resubmitted,
                default => throw new LogicException('Only draft and rejected announcements may be submitted for review.'),
            };

            $lockedAnnouncement->forceFill(['status' => AnnouncementStatus::InReview])->save();

            $lockedAnnouncement->reviews()->create([
                'action' => $reviewAction,
                'reviewed_by' => $user->id,
            ]);

            $this->scheduleReviewerSubmissionNotification($lockedAnnouncement->id, $lockedAnnouncement->created_by, $user->id);

            $this->activityLogger->record(ActivityLogAdminEvent::AnnouncementSubmitted, $lockedAnnouncement, $user);

            return $lockedAnnouncement;
        });
    }

    /**
     * Approve an announcement when the reviewer has seen its latest submission.
     */
    public function approve(
        Announcement $announcement,
        User $user,
        int $expectedSubmissionReviewId,
        ?string $comment = null,
    ): Announcement {
        return $this->recordReviewDecision(
            $announcement,
            $user,
            $expectedSubmissionReviewId,
            AnnouncementStatus::Approved,
            AnnouncementReviewAction::Approved,
            ActivityLogAdminEvent::AnnouncementApproved,
            $comment,
        );
    }

    /**
     * Reject an announcement with a required comment of at most 1000 characters.
     */
    public function reject(
        Announcement $announcement,
        User $user,
        int $expectedSubmissionReviewId,
        string $comment,
    ): Announcement {
        throw_if(trim($comment) === '', InvalidArgumentException::class, 'A rejection comment is required.');

        throw_if(mb_strlen($comment) > 1000, InvalidArgumentException::class, 'A rejection comment may not exceed 1000 characters.');

        return $this->recordReviewDecision(
            $announcement,
            $user,
            $expectedSubmissionReviewId,
            AnnouncementStatus::Rejected,
            AnnouncementReviewAction::Rejected,
            ActivityLogAdminEvent::AnnouncementRejected,
            $comment,
        );
    }

    /**
     * Apply content and schedule; content changes to reviewed announcements start a new review.
     */
    public function update(Announcement $announcement, AnnouncementData $announcementData, User $user): Announcement
    {
        return DB::transaction(function () use ($announcement, $announcementData, $user): Announcement {
            $lockedAnnouncement = Announcement::query()
                ->lockForUpdate()
                ->whereKey($announcement->getKey())
                ->firstOrFail();
            $lockedAnnouncement->fill($announcementData->toModelAttributes());

            $changedAttributes = array_keys($lockedAnnouncement->getDirty());

            if ($changedAttributes === []) {
                return $lockedAnnouncement;
            }

            $hasContentChanges = array_intersect($changedAttributes, self::CONTENT_ATTRIBUTES) !== [];

            $requiresResubmission = $hasContentChanges && in_array(
                $lockedAnnouncement->status,
                [AnnouncementStatus::Approved, AnnouncementStatus::InReview],
                true,
            );

            if ($requiresResubmission && $lockedAnnouncement->status === AnnouncementStatus::Approved) {
                $lockedAnnouncement->forceFill(['status' => AnnouncementStatus::InReview]);
            }

            $lockedAnnouncement->save();

            if ($requiresResubmission) {
                $this->recordResubmission($lockedAnnouncement, $user, $changedAttributes);
            } else {
                $this->activityLogger->record(
                    ActivityLogAdminEvent::AnnouncementUpdated,
                    $lockedAnnouncement,
                    $user,
                    ['changed_attributes' => $changedAttributes],
                );
            }

            return $lockedAnnouncement;
        });
    }

    /**
     * Resubmit an approved or in-review announcement when its image changes after the form data is saved.
     */
    public function resubmitForImageChange(Announcement $announcement, User $user): Announcement
    {
        return DB::transaction(function () use ($announcement, $user): Announcement {
            $lockedAnnouncement = Announcement::query()
                ->lockForUpdate()
                ->whereKey($announcement->getKey())
                ->firstOrFail();

            if (! \in_array($lockedAnnouncement->status, [AnnouncementStatus::Approved, AnnouncementStatus::InReview], true)) {
                return $lockedAnnouncement;
            }

            if ($lockedAnnouncement->status === AnnouncementStatus::Approved) {
                $lockedAnnouncement->forceFill(['status' => AnnouncementStatus::InReview])->save();
            }

            $this->recordResubmission($lockedAnnouncement, $user, ['image']);

            return $lockedAnnouncement;
        });
    }

    /**
     * End a running announcement now, so it stops showing right away.
     *
     * @throws LogicException when the announcement has not started or already ended
     */
    public function unpublish(Announcement $announcement, User $user): Announcement
    {
        DB::transaction(function () use ($announcement, $user): void {
            $lockedAnnouncement = Announcement::query()
                ->lockForUpdate()
                ->whereKey($announcement->getKey())
                ->firstOrFail();

            throw_unless(
                $lockedAnnouncement->status === AnnouncementStatus::Approved,
                LogicException::class,
                'Only approved announcements may be unpublished.',
            );

            $now = now();

            throw_if($lockedAnnouncement->starts_at->isAfter($now), LogicException::class, 'The announcement has not started yet.');

            throw_if(
                $lockedAnnouncement->ends_at !== null && ! $lockedAnnouncement->ends_at->isAfter($now),
                LogicException::class,
                'The announcement already ended.',
            );

            $lockedAnnouncement->forceFill(['ends_at' => $now])->save();

            $this->activityLogger->record(ActivityLogAdminEvent::AnnouncementUnpublished, $lockedAnnouncement, $user);

            if ($lockedAnnouncement->created_by !== null && $lockedAnnouncement->created_by !== $user->id) {
                $this->scheduleAuthorUnpublishNotification($lockedAnnouncement->id, $lockedAnnouncement->created_by);
            }
        });

        return $announcement->refresh();
    }

    /**
     * Copy an announcement and its image as a new one scheduled for tomorrow and without end date,
     * so the copy is never shown before someone reviews it. The copy starts without clicks, and the click count the
     * admin listing loads is not a column, so it is left out.
     */
    public function duplicate(Announcement $announcement, User $user): Announcement
    {
        return DB::transaction(function () use ($announcement, $user): Announcement {
            $copy = $announcement->replicate(['created_at', 'updated_at', 'clicked_by_count']);

            $copy->forceFill([
                'starts_at' => now()->addDay(),
                'ends_at' => null,
                'status' => AnnouncementStatus::Draft,
                'created_by' => $user->id,
            ])->save();

            $announcement->getFirstMedia(Announcement::IMAGE_MEDIA_COLLECTION)
                ?->copy($copy, Announcement::IMAGE_MEDIA_COLLECTION);

            $this->activityLogger->record(
                ActivityLogAdminEvent::AnnouncementDuplicated,
                $copy,
                $user,
                ['source_announcement_id' => $announcement->id],
            );

            return $copy;
        });
    }

    /**
     * Delete an announcement with its image, dismissals and clicks; the audit keeps its id.
     */
    public function delete(Announcement $announcement, User $user): void
    {
        DB::transaction(function () use ($announcement, $user): void {
            $this->activityLogger->record(ActivityLogAdminEvent::AnnouncementDeleted, $announcement, $user);

            $announcement->delete();
        });
    }

    /**
     * Lock the announcement and latest submission before persisting a review decision.
     */
    private function recordReviewDecision(
        Announcement $announcement,
        User $user,
        int $expectedSubmissionReviewId,
        AnnouncementStatus $announcementStatus,
        AnnouncementReviewAction $announcementReviewAction,
        ActivityLogAdminEvent $activityLogAdminEvent,
        ?string $comment,
    ): Announcement {
        return DB::transaction(function () use (
            $announcement,
            $user,
            $expectedSubmissionReviewId,
            $announcementStatus,
            $announcementReviewAction,
            $activityLogAdminEvent,
            $comment,
        ): Announcement {
            $lockedAnnouncement = Announcement::query()
                ->lockForUpdate()
                ->whereKey($announcement->getKey())
                ->firstOrFail();

            throw_if($lockedAnnouncement->status !== AnnouncementStatus::InReview, LogicException::class, 'Only announcements in review may be approved or rejected.');

            $latestSubmission = AnnouncementReview::query()
                ->where('announcement_id', $lockedAnnouncement->getKey())
                ->whereIn('action', AnnouncementReviewAction::submissionValues())
                ->latest()
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            throw_unless($latestSubmission instanceof AnnouncementReview, LogicException::class, 'The announcement has no submission to review.');

            throw_if($latestSubmission->id !== $expectedSubmissionReviewId, LogicException::class, 'The announcement submission changed before it was reviewed.');

            throw_if($lockedAnnouncement->created_by === $user->id, LogicException::class, 'The announcement author may not review their own announcement.');

            throw_if($latestSubmission->reviewed_by === $user->id, LogicException::class, 'The latest submitter may not review their own submission.');

            $lockedAnnouncement->forceFill(['status' => $announcementStatus])->save();

            $lockedAnnouncement->reviews()->create([
                'action' => $announcementReviewAction,
                'comment' => $comment,
                'reviewed_by' => $user->id,
            ]);

            $this->activityLogger->record($activityLogAdminEvent, $lockedAnnouncement, $user);

            $this->scheduleAuthorDecisionNotification(
                $lockedAnnouncement->id,
                $lockedAnnouncement->created_by,
                $announcementReviewAction,
                $comment,
            );

            return $lockedAnnouncement;
        });
    }

    /**
     * Record a fresh submission and audit the changed attributes.
     *
     * @param  list<string>  $changedAttributes
     */
    private function recordResubmission(Announcement $announcement, User $user, array $changedAttributes): void
    {
        $announcement->reviews()->create([
            'action' => AnnouncementReviewAction::Resubmitted,
            'reviewed_by' => $user->id,
        ]);

        $this->activityLogger->record(
            ActivityLogAdminEvent::AnnouncementUpdated,
            $announcement,
            $user,
            ['changed_attributes' => $changedAttributes],
        );

        $this->activityLogger->record(ActivityLogAdminEvent::AnnouncementSubmitted, $announcement, $user);
        $this->scheduleReviewerSubmissionNotification($announcement->id, $announcement->created_by, $user->id);
    }

    /**
     * Schedule a content-free notification for reviewers after the submission commits, with a button that opens the
     * announcement in the panel.
     */
    private function scheduleReviewerSubmissionNotification(int $announcementId, ?int $authorId, int $actorId): void
    {
        DB::afterCommit(function () use ($announcementId, $authorId, $actorId): void {
            $excludedUserIds = [$actorId];

            if ($authorId !== null) {
                $excludedUserIds[] = $authorId;
            }

            /** @var Collection<int, User> $reviewers */
            $reviewers = User::query()
                ->permission(AdminPermission::AdminAnnouncementsReview)
                ->whereNotIn('id', $excludedUserIds)
                ->get();

            foreach ($reviewers as $reviewer) {
                $this->withLocale($reviewer->preferred_locale->value, function () use ($reviewer, $announcementId): void {
                    Notification::make()
                        ->title(TranslatedText::of('admin/announcements.notifications.submitted.title'))
                        ->body(TranslatedText::of('admin/announcements.notifications.submitted.body'))
                        ->actions([$this->openAnnouncementAction($announcementId, 'admin/announcements.notifications.submitted.open')])
                        ->sendToDatabase($reviewer);
                });
            }
        });
    }

    /**
     * Schedule the review decision and optional comment for the author after commit, with a button that opens the
     * announcement in the panel.
     */
    private function scheduleAuthorDecisionNotification(
        int $announcementId,
        ?int $authorId,
        AnnouncementReviewAction $announcementReviewAction,
        ?string $comment,
    ): void {
        if ($authorId === null) {
            return;
        }

        DB::afterCommit(function () use ($announcementId, $authorId, $announcementReviewAction, $comment): void {
            $author = User::query()->find($authorId);

            if (! $author instanceof User) {
                return;
            }

            $this->withLocale($author->preferred_locale->value, function () use ($author, $announcementId, $announcementReviewAction, $comment): void {
                if ($announcementReviewAction === AnnouncementReviewAction::Approved) {
                    $title = TranslatedText::of('admin/announcements.notifications.approved.title');
                    $openLabelKey = 'admin/announcements.notifications.approved.open';
                    $body = $comment === null
                        ? TranslatedText::of('admin/announcements.notifications.approved.body')
                        : TranslatedText::of(
                            'admin/announcements.notifications.approved.body_with_comment',
                            ['comment' => $comment],
                        );
                } elseif ($announcementReviewAction === AnnouncementReviewAction::Rejected) {
                    throw_if($comment === null, LogicException::class, 'Rejected announcements require a review comment.');
                    $title = TranslatedText::of('admin/announcements.notifications.rejected.title');
                    $openLabelKey = 'admin/announcements.notifications.rejected.open';
                    $body = TranslatedText::of(
                        'admin/announcements.notifications.rejected.body',
                        ['comment' => $comment],
                    );
                } else {
                    throw new LogicException('Only approval decisions may notify announcement authors.');
                }

                Notification::make()
                    ->title($title)
                    ->body($body)
                    ->actions([$this->openAnnouncementAction($announcementId, $openLabelKey)])
                    ->sendToDatabase($author);
            });
        });
    }

    /**
     * Schedule a content-free notification for the author after commit when another administrator unpublished their
     * announcement, with a button that opens it in the panel.
     */
    private function scheduleAuthorUnpublishNotification(int $announcementId, int $authorId): void
    {
        DB::afterCommit(function () use ($announcementId, $authorId): void {
            $author = User::query()->find($authorId);

            if (! $author instanceof User) {
                return;
            }

            $this->withLocale($author->preferred_locale->value, function () use ($author, $announcementId): void {
                Notification::make()
                    ->title(TranslatedText::of('admin/announcements.notifications.unpublished.title'))
                    ->body(TranslatedText::of('admin/announcements.notifications.unpublished.body'))
                    ->actions([$this->openAnnouncementAction($announcementId, 'admin/announcements.notifications.unpublished.open')])
                    ->sendToDatabase($author);
            });
        });
    }

    /**
     * A notification button that opens the announcement's detail in the admin panel and marks the notification as
     * read. It points at the panel's named route, so this module does not depend on the Admin module's classes.
     */
    private function openAnnouncementAction(int $announcementId, string $labelKey): Action
    {
        return Action::make('open')
            ->label(TranslatedText::of($labelKey))
            ->button()
            ->url(route('filament.admin.resources.announcements.view', ['record' => $announcementId]))
            ->markAsRead();
    }

    /**
     * Run a notification callback in the recipient's language and restore the current language.
     */
    private function withLocale(string $locale, Closure $callback): void
    {
        $currentLocale = App::getLocale();
        App::setLocale($locale);

        try {
            $callback();
        } finally {
            App::setLocale($currentLocale);
        }
    }
}
