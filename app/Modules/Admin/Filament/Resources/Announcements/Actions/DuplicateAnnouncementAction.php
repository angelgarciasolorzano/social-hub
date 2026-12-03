<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Actions;

use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\ResolvesAnnouncementAdministrator;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class DuplicateAnnouncementAction
{
    use ResolvesAnnouncementAdministrator;

    /**
     * Copy the announcement as a new one scheduled for tomorrow, then open the copy to review it.
     */
    public static function make(): Action
    {
        return Action::make('duplicate')
            ->label(TranslatedText::of('admin/announcements.actions.duplicate'))
            ->icon(Heroicon::OutlinedSquare2Stack)
            ->authorize('replicate')
            ->requiresConfirmation()
            ->modalDescription(TranslatedText::of('admin/announcements.actions.duplicate_description'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.actions.duplicated'))
            ->action(function (Action $action, Announcement $record): void {
                $announcement = resolve(AnnouncementService::class)->duplicate($record, self::administrator());

                $action->success();
                $action->redirect(AnnouncementResource::getUrl('edit', ['record' => $announcement]));
            });
    }
}
