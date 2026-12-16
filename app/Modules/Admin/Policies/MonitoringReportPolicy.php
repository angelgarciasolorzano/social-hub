<?php

declare(strict_types=1);

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\User\Models\User;

/**
 * Who sees, downloads, asks for and deletes the monitoring reports. Whoever sees the monitoring may do all of it with
 * their own reports and read the ones of others, which only repeat what the panel shows; deleting the report of
 * somebody else is for the operators. Filament allows an ability its policy does not name, so every other write is
 * named and denied here.
 */
final class MonitoringReportPolicy
{
    public function viewAny(User $authenticatedUser): bool
    {
        return $this->seesMonitoring($authenticatedUser);
    }

    public function view(User $authenticatedUser): bool
    {
        return $this->seesMonitoring($authenticatedUser);
    }

    public function download(User $authenticatedUser): bool
    {
        return $this->seesMonitoring($authenticatedUser);
    }

    public function create(User $authenticatedUser): bool
    {
        return $this->seesMonitoring($authenticatedUser);
    }

    public function delete(User $authenticatedUser, MonitoringReport $monitoringReport): bool
    {
        if (! $this->seesMonitoring($authenticatedUser)) {
            return false;
        }

        return $monitoringReport->requested_by_user_id === $authenticatedUser->id
            || $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    public function update(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }

    public function restore(): bool
    {
        return false;
    }

    public function restoreAny(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }

    public function forceDeleteAny(): bool
    {
        return false;
    }

    public function replicate(): bool
    {
        return false;
    }

    public function reorder(): bool
    {
        return false;
    }

    private function seesMonitoring(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }
}
