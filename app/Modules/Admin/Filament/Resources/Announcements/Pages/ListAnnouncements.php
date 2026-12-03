<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Pages;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementsOverview;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Override;

class ListAnnouncements extends ListRecords
{
    #[Override]
    protected static string $resource = AnnouncementResource::class;

    /**
     * Split the announcements by their schedule, with the same date rule the application uses to show them,
     * plus the running dialogs with their count, so administrators notice how many interrupt users at once.
     *
     * @return array<string, Tab>
     */
    #[Override]
    public function getTabs(): array
    {
        $tabs = [
            'scheduled' => Tab::make(TranslatedText::of('admin/announcements.tabs.scheduled'))->modifyQueryUsing($this->onlyScheduled(...)),
            'active' => Tab::make(TranslatedText::of('admin/announcements.tabs.active'))->modifyQueryUsing($this->onlyRunning(...)),
            'expired' => Tab::make(TranslatedText::of('admin/announcements.tabs.expired'))->modifyQueryUsing($this->onlyEnded(...)),
            'active_dialogs' => Tab::make(TranslatedText::of('admin/announcements.tabs.active_dialogs'))
                ->modifyQueryUsing($this->onlyRunningDialogs(...))
                ->badge(Announcement::query()
                    ->approved()
                    ->running()
                    ->dialogs()
                    ->count())
                ->badgeColor('warning')
                ->badgeTooltip(TranslatedText::of('admin/announcements.tabs.active_dialogs_tooltip')),
            'all' => Tab::make(TranslatedText::of('admin/announcements.tabs.all')),
        ];

        if (! $this->canReviewAnnouncements()) {
            return $tabs;
        }

        return [
            'pending_review' => Tab::make(TranslatedText::of('admin/announcements.tabs.pending_review'))
                ->modifyQueryUsing($this->onlyPendingReview(...))
                ->badge(Announcement::query()
                    ->where('status', AnnouncementStatus::InReview->value)
                    ->count())
                ->badgeColor('warning'),
            ...$tabs,
        ];
    }

    /**
     * @return CreateAction[]
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<class-string<Widget>>
     */
    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            AnnouncementsOverview::class,
        ];
    }

    #[Override]
    public function getDefaultActiveTab(): string
    {
        return 'active';
    }

    /**
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private function onlyScheduled(Builder $query): Builder
    {
        return $query->scheduled();
    }

    /**
     * Limit the list to what users see now: approved announcements that are running, never drafts or announcements in
     * review whose dates have arrived.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private function onlyRunning(Builder $query): Builder
    {
        return $query->approved()->running();
    }

    /**
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private function onlyRunningDialogs(Builder $query): Builder
    {
        return $query
            ->approved()
            ->running()
            ->dialogs();
    }

    /**
     * Limit the list to announcements waiting for review.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private function onlyPendingReview(Builder $query): Builder
    {
        return $query->where('status', AnnouncementStatus::InReview->value);
    }

    /**
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    private function onlyEnded(Builder $query): Builder
    {
        return $query->ended();
    }

    private function canReviewAnnouncements(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminAnnouncementsReview->value);
    }
}
