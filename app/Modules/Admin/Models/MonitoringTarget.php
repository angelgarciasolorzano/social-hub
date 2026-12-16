<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\MonitoringTargetFactory;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * What an administrator set for a health check or a scheduled task: its severity (null keeps the one of the
 * configuration) and until when its incident notices are silenced. `target_key` is the stored name of the check or
 * task. Only the checks and tasks someone changed have a row.
 *
 * @property int $id
 * @property MonitoringTargetType $target_type
 * @property string $target_key
 * @property MonitoringSeverity|null $severity
 * @property CarbonImmutable|null $silenced_until
 * @property string|null $silence_reason
 * @property int|null $silenced_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $silencedBy
 *
 * @mixin IdeHelperMonitoringTarget
 */
#[UseFactory(MonitoringTargetFactory::class)]
#[Fillable([
    'target_type',
    'target_key',
    'severity',
    'silenced_until',
    'silence_reason',
    'silenced_by_user_id',
])]
class MonitoringTarget extends Model
{
    /** @use HasFactory<MonitoringTargetFactory> */
    use HasFactory;

    /**
     * Whether its incident notices are silenced now.
     */
    public function isSilenced(): bool
    {
        return $this->silenced_until?->isFuture() ?? false;
    }

    /**
     * Get the administrator who silenced it, if the account still exists.
     *
     * @return BelongsTo<User, $this>
     */
    public function silencedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'silenced_by_user_id');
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
            'severity' => MonitoringSeverity::class,
            'silenced_until' => 'immutable_datetime',
        ];
    }
}
