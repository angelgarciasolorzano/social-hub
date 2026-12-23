<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What an administrator does with a monitoring incident: take it to review it, resolve it, or add a note to its
 * timeline. Only an administrator who may run the monitoring checks can do any of them. Each one adds an entry to the
 * incident's timeline and is audited, never with the message of the check or task nor the text of a note. An incident
 * someone else already took or resolved, or that recovered meanwhile, stays as it is.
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
     * Resolve each of the incidents as `resolve()` does, each one in its own transaction and with its own audit entry,
     * and return how many changed. One that someone else resolved meanwhile, or that recovered, is skipped. Nothing
     * changes when the administrator may not run checks.
     *
     * @param  list<MonitoringIncident>  $monitoringIncidents
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function resolveMany(User $user, array $monitoringIncidents): int
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);

        $resolvedCount = 0;

        foreach ($monitoringIncidents as $monitoringIncident) {
            if ($this->resolve($user, $monitoringIncident)) {
                $resolvedCount++;
            }
        }

        return $resolvedCount;
    }

    /**
     * Add a note to the incident's timeline with the administrator as its author, in any status, resolved included; the
     * incident itself does not change. The text is kept without its surrounding spaces and the audit never has it.
     *
     * @throws AuthorizationException when the administrator may not run checks
     * @throws InvalidArgumentException when the note is empty or longer than `MonitoringIncidentEvent::NOTE_MAX_LENGTH`
     */
    public function addNote(User $user, MonitoringIncident $monitoringIncident, string $text): MonitoringIncidentEvent
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);

        $note = trim($text);

        throw_if($note === '', InvalidArgumentException::class, 'The note is empty.');
        throw_if(
            mb_strlen($note) > MonitoringIncidentEvent::NOTE_MAX_LENGTH,
            InvalidArgumentException::class,
            'The note is longer than '.MonitoringIncidentEvent::NOTE_MAX_LENGTH.' characters.',
        );

        return DB::transaction(function () use ($user, $monitoringIncident, $note): MonitoringIncidentEvent {
            $monitoringIncidentEvent = $monitoringIncident->events()->create([
                'type' => MonitoringIncidentEventType::NoteAdded,
                'user_id' => $user->id,
                'message' => $note,
            ]);

            $this->audit(ActivityLogAdminEvent::MonitoringIncidentNoteAdded, $user, $monitoringIncident);

            return $monitoringIncidentEvent;
        });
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

            $this->audit($activityLogAdminEvent, $user, $lockedIncident);

            return true;
        });
    }

    /**
     * Record what the administrator did to the incident: which incident and its target, problem and severity only.
     */
    private function audit(ActivityLogAdminEvent $activityLogAdminEvent, User $user, MonitoringIncident $monitoringIncident): void
    {
        $this->activityLogger->record($activityLogAdminEvent, causer: $user, properties: [
            'incident_id' => $monitoringIncident->id,
            'target_type' => $monitoringIncident->target_type->value,
            'target' => $monitoringIncident->target_key,
            'kind' => $monitoringIncident->kind->value,
            'severity' => $monitoringIncident->severity->value,
        ]);
    }
}
