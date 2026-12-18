<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksAgenda;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Widgets\Widget;
use Override;

/**
 * Read-only list of the scheduled tasks that spatie/laravel-schedule-monitor registered, under the summary
 * and today's agenda: the status, next run and last duration of each task, filterable by status.
 */
class ScheduledTasks extends Page implements HasTable
{
    use InteractsWithTable;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.scheduled-tasks';

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.title');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.navigation_label');
    }

    /**
     * How many tasks are late or failed, or nothing when none is.
     */
    #[Override]
    public static function getNavigationBadge(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->problemScheduledTasks();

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
        $count = resolve(MonitoringNavigationCounts::class)->problemScheduledTasks();

        return $count === null ? null : trans_choice('admin/monitoring.navigation_badges.scheduled_tasks', $count);
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The summary and today's agenda, full width above the table.
     *
     * @return array<class-string<Widget>>
     */
    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            ScheduledTasksOverview::class,
            ScheduledTasksAgenda::class,
        ];
    }

    #[Override]
    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function table(Table $table): Table
    {
        return ScheduledTasksTable::configure($table);
    }
}
