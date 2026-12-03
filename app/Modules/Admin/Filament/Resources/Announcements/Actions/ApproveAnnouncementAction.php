<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Actions;

use App\Modules\Admin\Filament\Resources\Announcements\Concerns\DescribesAnnouncementOverlaps;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\SupportsAnnouncementReviewActions;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Schemas\Components\Callout;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class ApproveAnnouncementAction
{
    use DescribesAnnouncementOverlaps;
    use SupportsAnnouncementReviewActions;

    public static function make(): Action
    {
        return Action::make('approve')
            ->label(TranslatedText::of('admin/announcements.actions.approve.label'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Announcement $record): bool => self::canReviewAnnouncement($record))
            ->modalHeading(TranslatedText::of('admin/announcements.actions.approve.modal_heading'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/announcements.actions.approve.submit'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.notifications.approved.title'))
            ->failureNotificationTitle(TranslatedText::of('admin/announcements.actions.review_action_failed'))
            ->schema([
                Callout::make(TranslatedText::of('admin/announcements.form.overlapping_slot_heading'))
                    ->description(fn (Announcement $record): ?HtmlString => self::overlapWarning($record))
                    ->warning()
                    ->visible(fn (Announcement $record): bool => self::overlapWarning($record) instanceof HtmlString),
                self::expectedSubmissionReviewField(),
                self::reviewCommentField(isRequired: false),
            ])
            ->action(function (array $data, Action $action, Announcement $record, AnnouncementService $announcementService): void {
                $user = self::reviewAdministrator();
                Gate::forUser($user)->authorize('review', $record);

                $expectedSubmissionReviewId = self::expectedSubmissionReviewId($data);
                $comment = self::optionalComment($data);

                self::runReviewTransition($action, $record, fn (): Announcement => $announcementService->approve($record, $user, $expectedSubmissionReviewId, $comment));
            });
    }

    /**
     * A warning naming the announcements this one would compete with for its presentation once approved, so the
     * reviewer knows before approving; it never blocks the approval. The titles are escaped and shown in bold.
     */
    private static function overlapWarning(Announcement $announcement): ?HtmlString
    {
        $overlappingAnnouncements = $announcement->overlappingAnnouncements();

        if ($overlappingAnnouncements->isEmpty()) {
            return null;
        }

        return new HtmlString(trans_choice('admin/announcements.actions.approve.overlap_warning', $overlappingAnnouncements->count(), [
            'titles' => $overlappingAnnouncements
                ->map(fn (Announcement $overlappingAnnouncement): string => self::overlapTitle($overlappingAnnouncement))
                ->implode(', '),
            'display' => e(self::overlapDisplayName($announcement->display)),
        ]));
    }
}
