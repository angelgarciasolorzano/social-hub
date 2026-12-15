<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;

trait SupportsAnnouncementReviewActions
{
    use ConstrainsAnnouncementSubmissionReview;
    use ResolvesAnnouncementAdministrator;

    /**
     * The longest comment a reviewer may leave.
     */
    private const int REVIEW_COMMENT_MAX_LENGTH = 1000;

    private static function canSubmitAnnouncement(Announcement $announcement): bool
    {
        $administrator = Filament::auth()->user();

        return $administrator instanceof User
            && $administrator->can(AdminPermission::AdminAnnouncementsUpdate->value)
            && $announcement->created_by === $administrator->id
            && \in_array($announcement->status, [AnnouncementStatus::Draft, AnnouncementStatus::Rejected], true);
    }

    private static function canReviewAnnouncement(Announcement $announcement): bool
    {
        $administrator = Filament::auth()->user();

        if (! $administrator instanceof User
            || ! $administrator->can(AdminPermission::AdminAnnouncementsReview->value)
            || $announcement->status !== AnnouncementStatus::InReview
            || $announcement->created_by === $administrator->id) {
            return false;
        }

        $latestSubmissionReview = self::latestSubmissionReview($announcement);

        return $latestSubmissionReview instanceof AnnouncementReview
            && $latestSubmissionReview->reviewed_by !== $administrator->id;
    }

    private static function latestSubmissionReview(Announcement $announcement): ?AnnouncementReview
    {
        if (! $announcement->relationLoaded('reviews')) {
            $announcement->load([
                'reviews' => static function (Relation $reviewQuery): void {
                    self::constrainLatestSubmissionReview($reviewQuery);
                },
            ]);
        }

        return $announcement->reviews->first();
    }

    /**
     * The hidden id of the submission the reviewer is looking at, so the review fails if it changed meanwhile.
     */
    private static function expectedSubmissionReviewField(): Hidden
    {
        return Hidden::make('expected_submission_review_id')
            ->default(fn (Announcement $record): ?int => self::latestSubmissionReview($record)?->id)
            ->required();
    }

    /**
     * The reviewer's comment, required when rejecting and optional when approving.
     */
    private static function reviewCommentField(bool $isRequired): Textarea
    {
        return Textarea::make('comment')
            ->label(TranslatedText::of('admin/announcements.actions.review_comment'))
            ->required($isRequired)
            ->maxLength(self::REVIEW_COMMENT_MAX_LENGTH)
            ->rows(4);
    }

    /**
     * Run a review step through the service: a step the announcement no longer allows shows the action's failure
     * notification, and either way the record reloads so the page shows its current status.
     *
     * @param  Closure(): mixed  $transition
     */
    private static function runReviewTransition(Action $action, Announcement $announcement, Closure $transition): void
    {
        try {
            $transition();
        } catch (LogicException) {
            $announcement->refresh();
            $action->failure();

            return;
        }

        $announcement->refresh();
        $action->success();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function expectedSubmissionReviewId(array $data): int
    {
        $expectedSubmissionReviewId = filter_var($data['expected_submission_review_id'] ?? null, FILTER_VALIDATE_INT);

        abort_unless(\is_int($expectedSubmissionReviewId) && $expectedSubmissionReviewId > 0, 422);

        return $expectedSubmissionReviewId;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function optionalComment(array $data): ?string
    {
        $comment = $data['comment'] ?? null;

        abort_unless($comment === null || \is_string($comment), 422);

        return \is_string($comment) && trim($comment) !== '' ? $comment : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function requiredComment(array $data): string
    {
        $comment = $data['comment'] ?? null;

        abort_unless(\is_string($comment), 422);

        return $comment;
    }
}
