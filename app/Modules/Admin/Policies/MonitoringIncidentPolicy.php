<?php

declare(strict_types=1);

namespace App\Modules\Admin\Policies;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\User\Models\User;

/**
 * Who sees the monitoring incidents and who takes, resolves or adds notes to them. The monitoring opens, updates and prunes them,
 * so nobody creates, edits or deletes one. Filament allows an ability its policy does not name, so every one that
 * changes a record is named and denied here.
 */
final class MonitoringIncidentPolicy
{
    public function viewAny(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function view(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function acknowledge(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    public function resolve(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    /**
     * Add a note to the incident's timeline, as whoever takes or resolves it.
     */
    public function addNote(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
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
}
