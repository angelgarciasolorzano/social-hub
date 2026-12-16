<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\MonitoringReportFactory;
use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Policies\MonitoringReportPolicy;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Override;
use RuntimeException;

/**
 * A PDF report of the monitoring that an administrator asked for. Its file, on a private disk, exists only
 * while it is ready: `disk`, `path`, `size` and `generated_at` are null before. `target_key` is the stored name of
 * the check or task it is about, or null when it covers everything.
 *
 * @property int $id
 * @property MonitoringReportType $type
 * @property MonitoringReportFormat $format
 * @property string|null $target_key
 * @property int $period_days
 * @property PreferredLocale $locale
 * @property MonitoringReportStatus $status
 * @property string|null $disk
 * @property string|null $path
 * @property int|null $size
 * @property int|null $requested_by_user_id
 * @property CarbonImmutable|null $generated_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $requestedBy
 *
 * @mixin IdeHelperMonitoringReport
 */
#[UseFactory(MonitoringReportFactory::class)]
#[UsePolicy(MonitoringReportPolicy::class)]
#[Fillable([
    'type',
    'format',
    'target_key',
    'period_days',
    'locale',
    'status',
    'disk',
    'path',
    'size',
    'requested_by_user_id',
    'generated_at',
])]
class MonitoringReport extends Model
{
    /** @use HasFactory<MonitoringReportFactory> */
    use HasFactory;

    use Prunable;

    /**
     * How many days a report and its file are kept.
     */
    public const int RETENTION_DAYS = 30;

    /**
     * Get the administrator who asked for it, if the account still exists.
     *
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * What it is about, in the current language: its type, and its check or task when it has one.
     */
    public function name(): string
    {
        $monitoringTargetType = $this->type->targetType();

        if ($monitoringTargetType === null || $this->target_key === null) {
            return $this->type->label();
        }

        return TranslatedText::of('admin/monitoring.reports.document.report_title', [
            'type' => $this->type->label(),
            'target' => $monitoringTargetType->targetLabel($this->target_key),
        ]);
    }

    /**
     * Delete its file, if it has one. A file that is already gone is not a failure; one that the disk could not
     * delete is, so that the report is kept and the file is not left behind with nothing pointing to it.
     *
     * @throws RuntimeException
     */
    public function deleteFile(): void
    {
        if ($this->disk === null || $this->path === null) {
            return;
        }

        throw_unless(
            Storage::disk($this->disk)->delete($this->path),
            RuntimeException::class,
            "The file of the monitoring report {$this->id} could not be deleted.",
        );
    }

    /**
     * The reports older than the retention, whatever their status.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * Delete the file before its report is pruned. When it fails, the report is kept for the next prune.
     */
    protected function pruning(): void
    {
        $this->deleteFile();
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
            'type' => MonitoringReportType::class,
            'format' => MonitoringReportFormat::class,
            'period_days' => 'integer',
            'locale' => PreferredLocale::class,
            'status' => MonitoringReportStatus::class,
            'size' => 'integer',
            'generated_at' => 'immutable_datetime',
        ];
    }
}
