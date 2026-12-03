<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Actions;

use App\Modules\Admin\Filament\Resources\Announcements\Concerns\DescribesAnnouncementPresentation;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

class PreviewAnnouncementAction
{
    use DescribesAnnouncementPresentation;

    /**
     * Show the announcement as users would see it, with its body sanitized.
     */
    public static function make(): Action
    {
        return Action::make('preview')
            ->label(TranslatedText::of('admin/announcements.actions.preview'))
            ->icon(Heroicon::OutlinedEye)
            ->authorize('view')
            ->modalHeading(TranslatedText::of('admin/announcements.actions.preview_heading'))
            ->modalContent(fn (Announcement $record): View => view('admin::filament.announcements.preview', [
                'announcement' => $record,
                'typeColor' => self::typeColor($record->type),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(TranslatedText::of('admin/announcements.actions.close'));
    }
}
