<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Pages\Queue\Tables\FailedJobsTable;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueThroughputChart;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadList;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Override;

/**
 * The queue page (`/admin/queue`): the header with Horizon's status and the job flow, the queues and the jobs per
 * minute from Horizon, then the jobs that failed, under the anchor the header's failed step links to, from Laravel's failed jobs table, newest first and filterable by queue, job and period. Opening
 * Horizon's own dashboard is offered only to the administrators its `viewHorizon` gate lets in, which is a list of
 * emails independent of the panel's permissions.
 */
class QueueMonitor extends Page implements HasTable
{
    use HasPageDescription;
    use InteractsWithTable;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    #[Override]
    protected static ?string $slug = 'queue';

    #[Override]
    protected string $view = 'admin::filament.queue.queue-monitor';

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/queue.title');
    }

    /**
     * What the page shows: how the background jobs move along, from waiting to finished or failed.
     */
    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(TranslatedText::of('admin/queue.description'));
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/queue.navigation_label');
    }

    /**
     * How many jobs failed in the last 24 hours, or nothing when none did.
     */
    #[Override]
    public static function getNavigationBadge(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failedJobs();

        return $count === null ? null : (string) $count;
    }

    #[Override]
    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    #[Override]
    public static function getNavigationBadgeTooltip(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failedJobs();

        return $count === null ? null : trans_choice('admin/monitoring.navigation_badges.queue', $count);
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The header with the job flow, the queues and the jobs per minute, full width above the failed jobs.
     *
     * @return array<class-string<Widget>>
     */
    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            QueueOverview::class,
            QueueWorkloadList::class,
            QueueThroughputChart::class,
        ];
    }

    #[Override]
    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function table(Table $table): Table
    {
        return FailedJobsTable::configure($table);
    }

    /**
     * @return array<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('openHorizon')
                ->label(TranslatedText::of('admin/queue.open_horizon'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(route('horizon.index'))
                ->openUrlInNewTab()
                ->visible(static fn (): bool => Gate::forUser(Filament::auth()->user())->allows('viewHorizon')),
        ];
    }
}
