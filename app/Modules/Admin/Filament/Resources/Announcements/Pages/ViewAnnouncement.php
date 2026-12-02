<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Pages;

use App\Modules\Admin\Filament\Resources\Announcements\Actions\ApproveAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\DuplicateAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\RejectAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\SubmitAnnouncementForReviewAction;
use App\Modules\Admin\Filament\Resources\Announcements\Actions\UnpublishAnnouncementAction;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementPerformanceOverview;
use App\Modules\Announcement\Models\Announcement;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Override;

class ViewAnnouncement extends ViewRecord
{
    #[Override]
    protected static string $resource = AnnouncementResource::class;

    /**
     * The review actions and Edit, then Duplicate and Unpublish now in a menu; the preview lives in the display
     * section. Unpublishing reloads the page so the status, the overlap warning and the performance widget update.
     *
     * @return array<Action|ActionGroup>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            SubmitAnnouncementForReviewAction::make(),
            ApproveAnnouncementAction::make(),
            RejectAnnouncementAction::make(),
            EditAction::make(),
            ActionGroup::make([
                DuplicateAnnouncementAction::make(),
                UnpublishAnnouncementAction::make()
                    ->successRedirectUrl(fn (Announcement $record): string => AnnouncementResource::getUrl('view', ['record' => $record])),
            ]),
        ];
    }

    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            AnnouncementPerformanceOverview::class,
        ];
    }
}
