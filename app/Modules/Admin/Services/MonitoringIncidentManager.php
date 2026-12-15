<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * What an administrator does with a monitoring incident: take it to review it, or resolve it. Only an administrator
 * who may run the monitoring checks can do either. Each change adds an entry to the incident's timeline and is
 * audited, never with the message of the check or task. An incident someone else already took or resolved, or that
 * recovered meanwhile, stays as it is.
 */
final readonly class MonitoringIncidentManager
{
    public function __construct(
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * Mark an open incident as under review by the administrator. Returns whether it changed.
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function acknowledge(User $user, MonitoringIncident $monitoringIncident): bool
    {
        return $this->change(
            $user,
            $monitoringIncident,
            [MonitoringIncidentStatus::Open],
            [
                'status' => MonitoringIncidentStatus::Acknowledged,
                'acknowledged_at' => CarbonImmutable::now(),
                'acknowledged_by_user_id' => $user->id,
            ],
            MonitoringIncidentEventType::Acknowledged,
            ActivityLogAdminEvent::MonitoringIncidentAcknowledged,
        );
    }

    /**
     * Resolve an incident nobody resolved yet. Returns whether it changed. It keeps its `active_key`, so the same
     * problem opens no other incident until its target recovers; if it gets worse before, this one opens again.
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function resolve(User $user, MonitoringIncident $monitoringIncident): bool
    {
        return $this->change(
            $user,
            $monitoringIncident,
            [MonitoringIncidentStatus::Open, MonitoringIncidentStatus::Acknowledged],
            [
                'status' => MonitoringIncidentStatus::Resolved,
                'resolved_at' => CarbonImmutable::now(),
                'resolved_by_user_id' => $user->id,
            ],
            MonitoringIncidentEventType::Resolved,
            ActivityLogAdminEvent::MonitoringIncidentResolved,
        );
    }

    /**
     * Apply the change when the stored incident is still in one of the given statuses.
     *
     * @param  list<MonitoringIncidentStatus>  $fromStatuses
     * @param  array<model-property<MonitoringIncident>, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    private function change(
        User $user,
        MonitoringIncident $monitoringIncident,
        array $fromStatuses,
        array $attributes,
        MonitoringIncidentEventType $monitoringIncidentEventType,
        ActivityLogAdminEvent $activityLogAdminEvent,
    ): bool {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);

        return DB::transaction(function () use ($user, $monitoringIncident, $fromStatuses, $attributes, $monitoringIncidentEventType, $activityLogAdminEvent): bool {
            $lockedIncident = MonitoringIncident::query()->lockForUpdate()->find($monitoringIncident->id);

            if (! $lockedIncident instanceof MonitoringIncident || ! \in_array($lockedIncident->status, $fromStatuses, true)) {
                return false;
            }

            $lockedIncident->update($attributes);
            $lockedIncident->events()->create(['type' => $monitoringIncidentEventType, 'user_id' => $user->id]);

            $this->activityLogger->record($activityLogAdminEvent, causer: $user, properties: [
                'incident_id' => $lockedIncident->id,
                'target_type' => $lockedIncident->target_type->value,
                'target' => $lockedIncident->target_key,
                'kind' => $lockedIncident->kind->value,
                'severity' => $lockedIncident->severity->value,
            ]);

            return true;
        });
    }
}
