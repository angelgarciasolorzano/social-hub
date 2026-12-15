<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The severity of each health check and scheduled task and the silence of its incident notices: the only reader of
 * the configured severities and the only writer of `MonitoringTarget`. Only an administrator who may run the
 * monitoring checks can change them. Every change is audited; a call that changes nothing is not.
 */
final readonly class MonitoringTargetSettings
{
    /**
     * How many days a silence lasts at most, so a forgotten one does not hide a problem forever.
     */
    public const int MAX_SILENCE_DAYS = 30;

    public const int REASON_MAX_LENGTH = 255;

    public function __construct(
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * The severity of the target's failures: the one an administrator chose, or the configured one.
     */
    public function severity(MonitoringTargetType $monitoringTargetType, string $targetKey): MonitoringSeverity
    {
        return $this->find($monitoringTargetType, $targetKey)->severity
            ?? $this->defaultSeverity($monitoringTargetType, $targetKey);
    }

    /**
     * The severity of the target's failures in the configuration.
     */
    public function defaultSeverity(MonitoringTargetType $monitoringTargetType, string $targetKey): MonitoringSeverity
    {
        $criticalTargets = Config::array('module.admin_monitoring.incidents.critical_targets.'.$monitoringTargetType->value);

        return \in_array($targetKey, $criticalTargets, true) ? MonitoringSeverity::Critical : MonitoringSeverity::Warning;
    }

    /**
     * Whether the target's incident notices are silenced now.
     */
    public function isSilenced(MonitoringTargetType $monitoringTargetType, string $targetKey): bool
    {
        return $this->find($monitoringTargetType, $targetKey)?->isSilenced() ?? false;
    }

    /**
     * Silence the target's incident notices until the given moment, replacing its current silence if it has one.
     *
     * @throws AuthorizationException when the administrator may not run checks
     * @throws InvalidArgumentException when the date is not in the next `MAX_SILENCE_DAYS` days, or the reason is blank or too long
     */
    public function silence(
        User $user,
        MonitoringTargetType $monitoringTargetType,
        string $targetKey,
        CarbonImmutable $until,
        string $reason,
    ): void {
        $this->authorize($user);

        $reason = trim($reason);

        throw_unless($until->isFuture(), InvalidArgumentException::class, 'A silence must end in the future.');
        throw_if($until->isAfter(CarbonImmutable::now()->addDays(self::MAX_SILENCE_DAYS)), InvalidArgumentException::class, 'The silence is too long.');
        throw_if($reason === '', InvalidArgumentException::class, 'A reason is required to silence the notices.');
        throw_if(mb_strlen($reason) > self::REASON_MAX_LENGTH, InvalidArgumentException::class, 'The reason is too long.');

        DB::transaction(function () use ($user, $monitoringTargetType, $targetKey, $until, $reason): void {
            $this->findOrCreateLocked($monitoringTargetType, $targetKey)->update([
                'silenced_until' => $until,
                'silence_reason' => $reason,
                'silenced_by_user_id' => $user->id,
            ]);

            $this->audit(ActivityLogAdminEvent::MonitoringTargetSilenced, $user, $monitoringTargetType, $targetKey, [
                'until' => $until->toIso8601String(),
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Turn the target's incident notices back on. One that is not silenced stays as it is.
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function unsilence(User $user, MonitoringTargetType $monitoringTargetType, string $targetKey): void
    {
        $this->authorize($user);

        DB::transaction(function () use ($user, $monitoringTargetType, $targetKey): void {
            $monitoringTarget = $this->find($monitoringTargetType, $targetKey, lockForUpdate: true);

            if (! $monitoringTarget instanceof MonitoringTarget || ! $monitoringTarget->isSilenced()) {
                return;
            }

            $monitoringTarget->update([
                'silenced_until' => null,
                'silence_reason' => null,
                'silenced_by_user_id' => null,
            ]);

            $this->audit(ActivityLogAdminEvent::MonitoringTargetUnsilenced, $user, $monitoringTargetType, $targetKey);
        });
    }

    /**
     * Change the severity of the target's failures; null goes back to the configured one.
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function changeSeverity(
        User $user,
        MonitoringTargetType $monitoringTargetType,
        string $targetKey,
        ?MonitoringSeverity $monitoringSeverity,
    ): void {
        $this->authorize($user);

        DB::transaction(function () use ($user, $monitoringTargetType, $targetKey, $monitoringSeverity): void {
            $defaultSeverity = $this->defaultSeverity($monitoringTargetType, $targetKey);
            $previousSeverity = $this->find($monitoringTargetType, $targetKey, lockForUpdate: true)?->severity;

            if ($previousSeverity === $monitoringSeverity) {
                return;
            }

            $this->findOrCreateLocked($monitoringTargetType, $targetKey)->update(['severity' => $monitoringSeverity]);

            $this->audit(ActivityLogAdminEvent::MonitoringSeverityChanged, $user, $monitoringTargetType, $targetKey, [
                'previous_severity' => ($previousSeverity ?? $defaultSeverity)->value,
                'severity' => ($monitoringSeverity ?? $defaultSeverity)->value,
                'uses_default' => ! $monitoringSeverity instanceof MonitoringSeverity,
            ]);
        });
    }

    private function find(
        MonitoringTargetType $monitoringTargetType,
        string $targetKey,
        bool $lockForUpdate = false,
    ): ?MonitoringTarget {
        $builder = MonitoringTarget::query()->where('target_type', $monitoringTargetType)->where('target_key', $targetKey);

        if ($lockForUpdate) {
            $builder->lockForUpdate();
        }

        return $builder->first();
    }

    /**
     * The target's row, created when nobody changed it before, locked until the transaction ends.
     */
    private function findOrCreateLocked(MonitoringTargetType $monitoringTargetType, string $targetKey): MonitoringTarget
    {
        $monitoringTarget = MonitoringTarget::query()->createOrFirst([
            'target_type' => $monitoringTargetType,
            'target_key' => $targetKey,
        ]);

        return MonitoringTarget::query()->lockForUpdate()->findOrFail($monitoringTarget->id);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(User $user): void
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);
    }

    /**
     * @param  array<string, scalar>  $properties
     */
    private function audit(
        ActivityLogAdminEvent $activityLogAdminEvent,
        User $user,
        MonitoringTargetType $monitoringTargetType,
        string $targetKey,
        array $properties = [],
    ): void {
        $this->activityLogger->record($activityLogAdminEvent, causer: $user, properties: [
            'target_type' => $monitoringTargetType->value,
            'target' => $targetKey,
            ...$properties,
        ]);
    }
}
