<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\MonitoringIncidentFactory;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Policies\MonitoringIncidentPolicy;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A problem of a health check or a scheduled task from its start to its recovery, however many runs it lasted.
 *
 * `resolved_at` is when it stopped being open, on its own or by an administrator; `recovered_at` is when the problem
 * went away. They differ when someone resolves an incident whose target still fails: it keeps its `active_key`, so
 * the same problem opens no other incident until it recovers; if it gets worse before, this one opens again. `subject` is the table of a growth anomaly.
 * `notified_severity` and `resolution_notified_at` are what was already announced.
 *
 * @property int $id
 * @property MonitoringTargetType $target_type
 * @property string $target_key
 * @property string|null $subject
 * @property MonitoringIncidentKind $kind
 * @property MonitoringSeverity $severity
 * @property MonitoringIncidentStatus $status
 * @property string|null $message
 * @property string|null $active_key
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $acknowledged_at
 * @property int|null $acknowledged_by_user_id
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by_user_id
 * @property CarbonImmutable|null $recovered_at
 * @property MonitoringSeverity|null $notified_severity
 * @property CarbonImmutable|null $resolution_notified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $acknowledgedBy
 * @property-read User|null $resolvedBy
 * @property-read Collection<int, MonitoringIncidentEvent> $events
 *
 * @mixin IdeHelperMonitoringIncident
 */
#[UseFactory(MonitoringIncidentFactory::class)]
#[UsePolicy(MonitoringIncidentPolicy::class)]
#[Fillable([
    'target_type',
    'target_key',
    'subject',
    'kind',
    'severity',
    'status',
    'message',
    'active_key',
    'opened_at',
    'acknowledged_at',
    'acknowledged_by_user_id',
    'resolved_at',
    'resolved_by_user_id',
    'recovered_at',
    'notified_severity',
    'resolution_notified_at',
])]
class MonitoringIncident extends Model
{
    /** @use HasFactory<MonitoringIncidentFactory> */
    use HasFactory;

    use MassPrunable;

    /**
     * How many days a recovered incident is kept.
     */
    public const int RETENTION_DAYS = 365;

    /**
     * The `active_key` of a problem: the same one for every run that reports it.
     */
    public static function activeKeyFor(
        MonitoringTargetType $monitoringTargetType,
        string $targetKey,
        MonitoringIncidentKind $monitoringIncidentKind,
        ?string $subject = null,
    ): string {
        return implode(':', array_filter(
            [$monitoringTargetType->value, $monitoringIncidentKind->value, $targetKey, $subject],
            static fn (?string $part): bool => $part !== null,
        ));
    }

    /**
     * How long it lasted until it was resolved, or lasts so far.
     */
    public function durationInSeconds(): int
    {
        return (int) $this->opened_at->diffInSeconds($this->resolved_at ?? CarbonImmutable::now(), absolute: true);
    }

    /**
     * How long it lasted, or lasts so far, in the current language and with its two largest units.
     */
    public function durationLabel(): string
    {
        return CarbonInterval::seconds($this->durationInSeconds())
            ->cascade()
            ->locale(app()->getLocale())
            ->forHumans(['parts' => 2]);
    }

    /**
     * The translated name of what is affected, with its subject when it has one.
     */
    public function targetLabel(): string
    {
        $targetLabel = $this->target_type->targetLabel($this->target_key);

        return $this->subject === null
            ? $targetLabel
            : TranslatedText::of('admin/monitoring.incidents.target_with_subject', ['target' => $targetLabel, 'subject' => $this->subject]);
    }

    /**
     * Whether an administrator resolved it while its target still fails.
     */
    public function isStillFailing(): bool
    {
        return $this->status === MonitoringIncidentStatus::Resolved && $this->recovered_at === null;
    }

    /**
     * Whether an administrator resolved it, also one whose account no longer exists. One that resolves on its own
     * is resolved and recovered at the same moment.
     */
    public function wasResolvedByHand(): bool
    {
        return $this->resolved_at !== null
            && ($this->resolved_by_user_id !== null || $this->recovered_at?->equalTo($this->resolved_at) !== true);
    }

    /**
     * Get the administrator who is reviewing it, if the account still exists.
     *
     * @return BelongsTo<User, $this>
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_user_id');
    }

    /**
     * Get the administrator who resolved it; null when it resolved on its own or the account was deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * Get the entries of its timeline, oldest first.
     *
     * @return HasMany<MonitoringIncidentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(MonitoringIncidentEvent::class)->orderBy('id');
    }

    /**
     * The incidents that recovered before the retention; one that has not recovered is never pruned.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('recovered_at', '<', CarbonImmutable::now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * Scope to the incidents nobody resolved and that did not resolve on their own.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function unresolved(Builder $builder): void
    {
        $builder->where('status', '!=', MonitoringIncidentStatus::Resolved);
    }

    /**
     * Scope to the incidents of a health check or scheduled task.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function forTarget(Builder $builder, MonitoringTargetType $monitoringTargetType, string $targetKey): void
    {
        $builder->where('target_type', $monitoringTargetType)->where('target_key', $targetKey);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'target_type' => MonitoringTargetType::class,
            'kind' => MonitoringIncidentKind::class,
            'severity' => MonitoringSeverity::class,
            'status' => MonitoringIncidentStatus::class,
            'opened_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'recovered_at' => 'immutable_datetime',
            'notified_severity' => MonitoringSeverity::class,
            'resolution_notified_at' => 'immutable_datetime',
        ];
    }
}
