<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns the states of the health checks and scheduled tasks into incidents: it opens one when a problem starts,
 * keeps it while the problem lasts and closes it when the target is healthy again. It can run as often as needed,
 * and by two processes at once: the unique `active_key` allows one active incident per problem. It sends nothing.
 *
 * An incident only goes up in severity, so one that was critical stays critical until it closes. One an
 * administrator resolved by hand is left alone until its target recovers, unless the problem gets worse: then it
 * opens again.
 */
final readonly class MonitoringIncidentTracker
{
    public function __construct(
        private MonitoringTargetSettings $monitoringTargetSettings,
    ) {}

    /**
     * Open, update or close the incidents of the given kind. Only the targets in the list are looked at.
     *
     * @param  list<MonitoringStateData>  $states
     */
    public function apply(array $states, MonitoringIncidentKind $monitoringIncidentKind): void
    {
        $activeIncidents = $this->activeIncidents()->keyBy('active_key');

        foreach ($states as $state) {
            if ($state->state === MonitoringState::Unknown) {
                continue;
            }

            $activeKey = MonitoringIncident::activeKeyFor($state->targetType, $state->targetKey, $monitoringIncidentKind, $state->subject);
            $activeIncident = $activeIncidents->get($activeKey);

            if ($state->state === MonitoringState::Healthy) {
                if ($activeIncident instanceof MonitoringIncident) {
                    $this->close($activeIncident, MonitoringIncidentEventType::Recovered);
                }

                continue;
            }

            if ($activeIncident instanceof MonitoringIncident) {
                $this->update($activeIncident, $state);
            } else {
                $this->open($state, $monitoringIncidentKind, $activeKey);
            }
        }
    }

    /**
     * Close the active incidents, of any kind, whose health check or scheduled task is not in the list, which must
     * have every registered one. Nobody is told: the problem was not fixed, its target is gone.
     *
     * @param  list<MonitoringStateData>  $registeredStates
     */
    public function closeRemovedTargets(array $registeredStates): void
    {
        $registeredTargets = [];

        foreach ($registeredStates as $registeredState) {
            $registeredTargets[$registeredState->targetType->value][$registeredState->targetKey] = true;
        }

        foreach ($this->activeIncidents() as $activeIncident) {
            if (! isset($registeredTargets[$activeIncident->target_type->value][$activeIncident->target_key])) {
                $this->close($activeIncident, MonitoringIncidentEventType::TargetRemoved);
            }
        }
    }

    /**
     * The incidents whose problem has not gone away, also those resolved by hand.
     *
     * @return Collection<int, MonitoringIncident>
     */
    private function activeIncidents(): Collection
    {
        return MonitoringIncident::query()->whereNotNull('active_key')->get();
    }

    /**
     * Open the incident of a problem, unless another process opened it since the active ones were read.
     */
    private function open(MonitoringStateData $monitoringStateData, MonitoringIncidentKind $monitoringIncidentKind, string $activeKey): void
    {
        $monitoringSeverity = $this->severityOf($monitoringStateData);

        DB::transaction(static function () use ($monitoringStateData, $monitoringIncidentKind, $activeKey, $monitoringSeverity): void {
            $monitoringIncident = MonitoringIncident::query()->createOrFirst(['active_key' => $activeKey], [
                'target_type' => $monitoringStateData->targetType,
                'target_key' => $monitoringStateData->targetKey,
                'subject' => $monitoringStateData->subject,
                'kind' => $monitoringIncidentKind,
                'severity' => $monitoringSeverity,
                'status' => MonitoringIncidentStatus::Open,
                'message' => $monitoringStateData->message,
                'opened_at' => $monitoringStateData->since ?? CarbonImmutable::now(),
            ]);

            if (! $monitoringIncident->wasRecentlyCreated) {
                return;
            }

            $monitoringIncident->events()->create([
                'type' => MonitoringIncidentEventType::Opened,
                'severity' => $monitoringSeverity,
                'message' => $monitoringStateData->message,
            ]);
        });
    }

    /**
     * Keep what the target reports now and raise the severity when the problem got worse, which also opens again an
     * incident resolved by hand.
     */
    private function update(MonitoringIncident $monitoringIncident, MonitoringStateData $monitoringStateData): void
    {
        $monitoringSeverity = $this->severityOf($monitoringStateData);

        if (! $this->isOutdated($monitoringIncident, $monitoringStateData, $monitoringSeverity)) {
            return;
        }

        DB::transaction(function () use ($monitoringIncident, $monitoringStateData, $monitoringSeverity): void {
            $lockedIncident = $this->lockActive($monitoringIncident);

            if (! $lockedIncident instanceof MonitoringIncident || ! $this->isOutdated($lockedIncident, $monitoringStateData, $monitoringSeverity)) {
                return;
            }

            $isWorse = $monitoringSeverity->isHigherThan($lockedIncident->severity);

            $lockedIncident->update([
                'severity' => $isWorse ? $monitoringSeverity : $lockedIncident->severity,
                'message' => $monitoringStateData->message ?? $lockedIncident->message,
            ]);

            if ($isWorse) {
                $this->reopenIfResolved($lockedIncident);

                $lockedIncident->events()->create([
                    'type' => MonitoringIncidentEventType::Escalated,
                    'severity' => $monitoringSeverity,
                    'message' => $monitoringStateData->message,
                ]);
            }
        });
    }

    /**
     * Open again an incident an administrator resolved, as one nobody took yet. Its timeline keeps who took it and
     * who resolved it, and its next resolution is announced again.
     */
    private function reopenIfResolved(MonitoringIncident $monitoringIncident): void
    {
        if ($monitoringIncident->status !== MonitoringIncidentStatus::Resolved) {
            return;
        }

        $monitoringIncident->update([
            'status' => MonitoringIncidentStatus::Open,
            'acknowledged_at' => null,
            'acknowledged_by_user_id' => null,
            'resolved_at' => null,
            'resolved_by_user_id' => null,
            'resolution_notified_at' => null,
        ]);
    }

    /**
     * Whether the incident is less severe than its problem or, while nobody resolved it, has an older message. A run
     * that reports no message keeps the last one.
     */
    private function isOutdated(
        MonitoringIncident $monitoringIncident,
        MonitoringStateData $monitoringStateData,
        MonitoringSeverity $monitoringSeverity,
    ): bool {
        if ($monitoringSeverity->isHigherThan($monitoringIncident->severity)) {
            return true;
        }

        return $monitoringIncident->status !== MonitoringIncidentStatus::Resolved
            && $monitoringStateData->message !== null
            && $monitoringStateData->message !== $monitoringIncident->message;
    }

    /**
     * End the incident's problem and free its `active_key`. One resolved by hand keeps who resolved it and when; the
     * rest are resolved now.
     */
    private function close(MonitoringIncident $monitoringIncident, MonitoringIncidentEventType $monitoringIncidentEventType): void
    {
        DB::transaction(function () use ($monitoringIncident, $monitoringIncidentEventType): void {
            $lockedIncident = $this->lockActive($monitoringIncident);

            if (! $lockedIncident instanceof MonitoringIncident) {
                return;
            }

            $now = CarbonImmutable::now();

            $lockedIncident->update([
                'status' => MonitoringIncidentStatus::Resolved,
                'active_key' => null,
                'resolved_at' => $lockedIncident->resolved_at ?? $now,
                'recovered_at' => $now,
                'resolution_notified_at' => $monitoringIncidentEventType === MonitoringIncidentEventType::TargetRemoved
                    ? $lockedIncident->resolution_notified_at ?? $now
                    : $lockedIncident->resolution_notified_at,
            ]);

            $lockedIncident->events()->create(['type' => $monitoringIncidentEventType]);
        });
    }

    /**
     * The stored incident, locked until the transaction ends, or null when another process already closed it.
     */
    private function lockActive(MonitoringIncident $monitoringIncident): ?MonitoringIncident
    {
        return MonitoringIncident::query()->whereNotNull('active_key')->lockForUpdate()->find($monitoringIncident->id);
    }

    /**
     * A failure has the severity of its target; a warning is never critical.
     */
    private function severityOf(MonitoringStateData $monitoringStateData): MonitoringSeverity
    {
        return $monitoringStateData->state === MonitoringState::Failing
            ? $this->monitoringTargetSettings->severity($monitoringStateData->targetType, $monitoringStateData->targetKey)
            : MonitoringSeverity::Warning;
    }
}
