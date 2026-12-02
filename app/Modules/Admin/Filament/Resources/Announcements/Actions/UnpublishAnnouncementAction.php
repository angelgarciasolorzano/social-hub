<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Actions;

use App\Modules\Admin\Filament\Concerns\ResolvesAnnouncementAdministrator;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Services\AnnouncementService;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use LogicException;

class UnpublishAnnouncementAction
{
    use ResolvesAnnouncementAdministrator;

    /**
     * End a running announcement now, so users stop seeing it.
     */
    public static function make(): Action
    {
        return Action::make('unpublish')
            ->label(TranslatedText::of('admin/announcements.actions.unpublish'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->visible(fn (Announcement $record): bool => $record->isRunning())
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(TranslatedText::of('admin/announcements.actions.unpublish_description'))
            ->successNotificationTitle(TranslatedText::of('admin/announcements.actions.unpublished'))
            ->failureNotificationTitle(TranslatedText::of('admin/announcements.actions.no_longer_running'))
            ->action(function (Action $action, Announcement $record): void {
                try {
                    resolve(AnnouncementService::class)->unpublish($record, self::administrator());
                } catch (LogicException) {
                    $action->failure();

                    return;
                }

                $action->success();
            });
    }
}
