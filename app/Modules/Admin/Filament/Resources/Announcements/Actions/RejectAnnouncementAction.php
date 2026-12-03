<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Actions;

use App\Modules\Admin\Filament\Resources\Announcements\Concerns\SupportsAnnouncementReviewActions;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class RejectAnnouncementAction
{
    use SupportsAnnouncementReviewActions;

    public static function make(): Action
    {
        return Action::make('reject')
            ->label(TranslatedText::of('admin/announcements.actions.reject.label'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Announcement $record): bool => self::canReviewAnnouncement($record))
            ->modalHeading(TranslatedText::of('admin/announcements.actions.reject.modal_heading'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/announcements.actions.reject.submit'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.notifications.rejected.title'))
            ->failureNotificationTitle(TranslatedText::of('admin/announcements.actions.review_action_failed'))
            ->schema([
                self::expectedSubmissionReviewField(),
                self::reviewCommentField(isRequired: true),
            ])
            ->action(function (array $data, Action $action, Announcement $record, AnnouncementService $announcementService): void {
                $user = self::reviewAdministrator();
                Gate::forUser($user)->authorize('review', $record);

                $expectedSubmissionReviewId = self::expectedSubmissionReviewId($data);
                $comment = self::requiredComment($data);

                self::runReviewTransition($action, $record, fn (): Announcement => $announcementService->reject($record, $user, $expectedSubmissionReviewId, $comment));
            });
    }
}
