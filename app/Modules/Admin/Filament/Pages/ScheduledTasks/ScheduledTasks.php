<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Override;

/**
 * Read-only list of the scheduled tasks that spatie/laravel-schedule-monitor registered, with the
 * last start, finish and failure of each one.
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
        return TranslatedText::of('admin/monitoring.scheduled_tasks.title');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/monitoring.scheduled_tasks.navigation_label');
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function table(Table $table): Table
    {
        return ScheduledTasksTable::configure($table);
    }
}
