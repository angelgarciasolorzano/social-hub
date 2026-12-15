<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * The approved announcements users see now, those that end first at the top and those without an end last, with
 * their clicks and closes counted in the same query. Guests' banners and announcements without a button have no
 * clicks to count.
 */
class RunningAnnouncementsTable extends TableWidget
{
    use FillsDashboardRows;
    use HasDashboardHeadingIcon;

    private const int ANNOUNCEMENT_LIMIT = 10;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('viewAny', Announcement::class);
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->heading(self::dashboardHeading(
                TranslatedText::of('admin/dashboard.running_announcements.heading'),
                Heroicon::OutlinedMegaphone,
            ))
            ->description(TranslatedText::of('admin/dashboard.running_announcements.description'))
            ->query(fn () => Announcement::query()
                ->approved()
                ->running()
                ->withCount(['clickedBy', 'dismissedBy'])
                ->orderByRaw('ends_at IS NULL')
                ->oldest('ends_at')
                ->oldest('id')
                ->limit(self::ANNOUNCEMENT_LIMIT))
            ->columns([
                TextColumn::make('title')
                    ->label(TranslatedText::of('admin/dashboard.running_announcements.columns.title'))
                    ->limit(80)
                    ->wrap(),
                TextColumn::make('display')
                    ->label(TranslatedText::of('admin/dashboard.running_announcements.columns.display'))
                    ->badge()
                    ->color('gray')
                    ->icon(fn (AnnouncementDisplay $state): Heroicon => self::displayIcon($state))
                    ->formatStateUsing(fn (AnnouncementDisplay $state): string => $state->label()),
                TextColumn::make('ends_at')
                    ->label(TranslatedText::of('admin/dashboard.running_announcements.columns.ends_at'))
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder(TranslatedText::of('admin/dashboard.running_announcements.no_end')),
                TextColumn::make('clicked_by_count')
                    ->label(TranslatedText::of('admin/dashboard.running_announcements.columns.clicks'))
                    ->state(fn (Announcement $announcement): ?int => $announcement->hasButton() && ! $announcement->display->isForGuests()
                        ? $announcement->clicked_by_count
                        : null)
                    ->placeholder('—')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('dismissed_by_count')
                    ->label(TranslatedText::of('admin/dashboard.running_announcements.columns.dismissals'))
                    ->numeric()
                    ->alignEnd(),
            ])
            ->recordUrl(fn (Announcement $announcement): ?string => AnnouncementResource::canView($announcement)
                ? AnnouncementResource::getUrl('view', ['record' => $announcement], panel: 'admin')
                : null)
            ->emptyStateHeading(TranslatedText::of('admin/dashboard.running_announcements.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/dashboard.running_announcements.empty_description'))
            ->paginated(false);
    }

    /**
     * The icon of a presentation, so its badge reads at a glance.
     */
    public static function displayIcon(AnnouncementDisplay $announcementDisplay): Heroicon
    {
        return match ($announcementDisplay) {
            AnnouncementDisplay::Toast => Heroicon::OutlinedBellAlert,
            AnnouncementDisplay::Card => Heroicon::OutlinedRectangleStack,
            AnnouncementDisplay::Feed => Heroicon::OutlinedNewspaper,
            AnnouncementDisplay::Dialog => Heroicon::OutlinedWindow,
            AnnouncementDisplay::Banner => Heroicon::OutlinedFlag,
        };
    }
}
