<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\ActivityLog\Enums\ActivityLogName;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\ActivityLog\Support\ActivityLogEventCatalog;
use App\Modules\Admin\Filament\Concerns\DescribesActivityLogParties;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * The latest events of the activity log, with who performed them and on what, by type and id only: the content of
 * posts and comments is never shown. Each row opens the event, and the header leads to the full log.
 */
class RecentActivityTable extends TableWidget
{
    use DescribesActivityLogParties;
    use FillsDashboardRows;
    use HasDashboardHeadingIcon;

    private const int EVENT_LIMIT = 10;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('viewAny', ActivityLog::class);
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->heading(self::dashboardHeading(
                TranslatedText::of('admin/dashboard.recent_activity.heading'),
                Heroicon::OutlinedClipboardDocumentList,
            ))
            ->description(TranslatedText::of('admin/dashboard.recent_activity.description'))
            ->query(fn () => ActivityLog::query()
                ->with(['causer', 'subject'])
                ->latest('id')
                ->limit(self::EVENT_LIMIT))
            ->columns([
                TextColumn::make('created_at')
                    ->label(TranslatedText::of('admin/common.fields.date'))
                    ->since()
                    ->dateTimeTooltip(),
                TextColumn::make('event')
                    ->label(TranslatedText::of('admin/activity-log.table.event'))
                    ->formatStateUsing(fn (string $state): string => ActivityLogEventCatalog::label($state))
                    ->icon(fn (ActivityLog $record): Heroicon => self::logIcon($record->log_name))
                    ->iconColor('gray'),
                TextColumn::make('causer_label')
                    ->label(TranslatedText::of('admin/activity-log.table.performed_by'))
                    ->state(fn (ActivityLog $activityLog): string => self::causerLabel($activityLog)),
                TextColumn::make('subject_label')
                    ->label(TranslatedText::of('admin/activity-log.table.subject'))
                    ->state(fn (ActivityLog $activityLog): string => self::subjectLabel($activityLog)),
            ])
            ->recordUrl(fn (ActivityLog $activityLog): string => ActivityLogResource::getUrl('view', ['record' => $activityLog], panel: 'admin'))
            ->headerActions([
                Action::make('viewAll')
                    ->label(TranslatedText::of('admin/dashboard.recent_activity.view_all'))
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->link()
                    ->url(ActivityLogResource::getUrl('index', panel: 'admin')),
            ])
            ->emptyStateHeading(TranslatedText::of('admin/dashboard.recent_activity.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/dashboard.recent_activity.empty_description'))
            ->paginated(false);
    }

    /**
     * The icon of the log an event belongs to, so the area of each event shows at a glance.
     */
    public static function logIcon(?string $logName): Heroicon
    {
        return match (ActivityLogName::tryFrom((string) $logName)) {
            ActivityLogName::Auth => Heroicon::OutlinedKey,
            ActivityLogName::Content => Heroicon::OutlinedDocumentText,
            ActivityLogName::Likes => Heroicon::OutlinedHeart,
            ActivityLogName::Friendships => Heroicon::OutlinedUserGroup,
            ActivityLogName::TrustedDevices => Heroicon::OutlinedDevicePhoneMobile,
            ActivityLogName::Account => Heroicon::OutlinedUserCircle,
            ActivityLogName::Admin => Heroicon::OutlinedShieldCheck,
            null => Heroicon::OutlinedBolt,
        };
    }
}
