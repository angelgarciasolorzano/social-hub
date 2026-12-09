<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Support\Translation\TranslatedText;
use App\User\Enums\AccountStatus;
use App\User\Models\AccountStatusChange;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Override;
use Throwable;

class OperationalSummaryWidget extends StatsOverviewWidget
{
    use ReadsDashboardBackupSummary;

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    protected function getHeading(): string
    {
        return TranslatedText::of('admin/dashboard.operational_summary.heading');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && (
                $authenticatedUser->can(AdminPermission::AdminUsersViewAny->value)
                || $authenticatedUser->can(AdminPermission::AdminActivityViewAny->value)
                || $authenticatedUser->can(AdminPermission::AdminBackupsView->value)
            );
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $authenticatedUser = auth('admin')->user();

        if (! $authenticatedUser instanceof User) {
            return [];
        }

        $stats = [];

        if ($authenticatedUser->can(AdminPermission::AdminUsersViewAny->value)) {
            $usersUrl = null;

            try {
                $usersUrl = UserResource::getUrl('index', panel: 'admin');
                $accountStatusSummary = $this->accountStatusSummary();

                $stats[] = Stat::make(
                    TranslatedText::of('admin/dashboard.operational_summary.account_status.label'),
                    trans_choice('admin/dashboard.operational_summary.account_status.active', $accountStatusSummary['active_accounts'])
                        .' · '.trans_choice('admin/dashboard.operational_summary.account_status.suspended', $accountStatusSummary['suspended_accounts']),
                )
                    ->description(trans_choice('admin/dashboard.operational_summary.account_status.recent_changes', $accountStatusSummary['recent_status_changes']))
                    ->color('primary')
                    ->url($usersUrl);
            } catch (Throwable $throwable) {
                report($throwable);

                $stats[] = Stat::make(TranslatedText::of('admin/dashboard.operational_summary.account_status.label'), TranslatedText::of('admin/common.unavailable'))
                    ->description(TranslatedText::of('admin/dashboard.operational_summary.account_status.unavailable'))
                    ->color('warning')
                    ->url($usersUrl);
            }
        }

        if ($authenticatedUser->can(AdminPermission::AdminActivityViewAny->value)) {
            $activityLogUrl = null;

            try {
                $activityLogUrl = ActivityLogResource::getUrl('index', panel: 'admin');
                $recentActivityCount = $this->recentActivityCount();

                $stats[] = Stat::make(TranslatedText::of('admin/dashboard.operational_summary.activity.label'), $recentActivityCount)
                    ->description(TranslatedText::of('admin/dashboard.operational_summary.activity.description'))
                    ->color('primary')
                    ->url($activityLogUrl);
            } catch (Throwable $throwable) {
                report($throwable);

                $stats[] = Stat::make(TranslatedText::of('admin/dashboard.operational_summary.activity.label'), TranslatedText::of('admin/common.unavailable'))
                    ->description(TranslatedText::of('admin/dashboard.operational_summary.activity.unavailable'))
                    ->color('warning')
                    ->url($activityLogUrl);
            }
        }

        if ($authenticatedUser->can(AdminPermission::AdminBackupsView->value)) {
            $backupsUrl = null;

            try {
                $backupsUrl = BackupManagement::getUrl(panel: 'admin');
                $backupSummary = $this->backupSummary($authenticatedUser);

                $stats[] = Stat::make(TranslatedText::of('admin/dashboard.operational_summary.backups.label'), $this->formatLatestBackupAge($backupSummary))
                    ->description($this->formatBackupDescription($backupSummary))
                    ->color($this->backupSummaryColor($backupSummary))
                    ->url($backupsUrl);
            } catch (Throwable $throwable) {
                report($throwable);

                $stats[] = Stat::make(TranslatedText::of('admin/dashboard.operational_summary.backups.label'), TranslatedText::of('admin/common.unavailable'))
                    ->description(TranslatedText::of('admin/dashboard.operational_summary.backups.unavailable'))
                    ->color('warning')
                    ->url($backupsUrl);
            }
        }

        return $stats;
    }

    /**
     * @return array{active_accounts: int, suspended_accounts: int, recent_status_changes: int}
     */
    private function accountStatusSummary(): array
    {
        $activeAccounts = User::query()
            ->toBase()
            ->where('status', AccountStatus::Active->value)
            ->count();
        $suspendedAccounts = User::query()
            ->toBase()
            ->where('status', AccountStatus::Suspended->value)
            ->count();

        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->subDays(6)->startOfDay();
        $recentStatusChanges = AccountStatusChange::query()
            ->toBase()
            ->whereBetween('created_at', [$start, $end], 'and')
            ->count();

        return [
            'active_accounts' => $activeAccounts,
            'suspended_accounts' => $suspendedAccounts,
            'recent_status_changes' => $recentStatusChanges,
        ];
    }

    private function recentActivityCount(): int
    {
        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->subDays(6)->startOfDay();

        return ActivityLog::query()
            ->toBase()
            ->whereBetween('created_at', [$start, $end], 'and')
            ->count();
    }
}
