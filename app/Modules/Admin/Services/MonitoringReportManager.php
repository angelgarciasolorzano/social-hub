<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Exceptions\MonitoringReportRejectedException;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What an administrator does with the monitoring reports: ask for one, download it or delete it, as
 * MonitoringReportPolicy allows. It is the only class that creates and deletes them from the panel, and each action
 * is audited.
 */
final readonly class MonitoringReportManager
{
    /**
     * How many reports an administrator can have waiting at the same time.
     */
    public const int MAX_PENDING = 3;

    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Create a pending report, in the language of the administrator, and send it to the queue. `$targetKey` is the
     * stored name of the check or task, for the types that are about one.
     *
     * @throws AuthorizationException when the administrator may not see the monitoring
     * @throws MonitoringReportRejectedException
     */
    public function request(User $user, MonitoringReportType $monitoringReportType, int $periodDays, ?string $targetKey = null): MonitoringReport
    {
        Gate::forUser($user)->authorize('create', MonitoringReport::class);

        throw_unless(\in_array($periodDays, $monitoringReportType->periods(), true), MonitoringReportRejectedException::invalidPeriod());

        $monitoringTargetType = $monitoringReportType->targetType();
        throw_unless($this->acceptsTarget($monitoringTargetType, $targetKey), MonitoringReportRejectedException::unknownTarget());

        return DB::transaction(function () use ($user, $monitoringReportType, $periodDays, $targetKey): MonitoringReport {
            $this->assertMayWaitForAnother($user);

            $monitoringReport = MonitoringReport::query()->create([
                'type' => $monitoringReportType,
                'format' => MonitoringReportFormat::Pdf,
                'target_key' => $targetKey,
                'period_days' => $periodDays,
                'locale' => $user->preferred_locale,
                'status' => MonitoringReportStatus::Pending,
                'requested_by_user_id' => $user->id,
            ]);

            $this->audit(ActivityLogAdminEvent::MonitoringReportRequested, $user, $monitoringReport);

            dispatch(new GenerateMonitoringReport($monitoringReport))->afterCommit();

            return $monitoringReport;
        });
    }

    /**
     * The file of a ready report, sent through the application: its disk has no public address.
     *
     * @throws AuthorizationException when the administrator may not see the monitoring
     * @throws MonitoringReportRejectedException when the report has no file or it is no longer in its disk
     */
    public function download(User $user, MonitoringReport $monitoringReport): StreamedResponse
    {
        Gate::forUser($user)->authorize('download', $monitoringReport);

        $path = $monitoringReport->path;
        throw_if($monitoringReport->disk === null || $path === null, MonitoringReportRejectedException::missingFile());

        $disk = Storage::disk($monitoringReport->disk);
        throw_unless($disk->exists($path), MonitoringReportRejectedException::missingFile());

        $this->audit(ActivityLogAdminEvent::MonitoringReportDownloaded, $user, $monitoringReport);

        return $disk->download($path, $this->fileName($monitoringReport), [
            'Content-Type' => $monitoringReport->format->mimeType(),
        ]);
    }

    /**
     * Delete the report and its file. Returns false when somebody else already deleted it. One that is still being
     * generated can be deleted too: MonitoringReportGenerator then keeps no file.
     *
     * @throws AuthorizationException when it is not theirs and they may not run checks
     * @throws RuntimeException when the disk could not delete the file; the report is kept
     */
    public function delete(User $user, MonitoringReport $monitoringReport): bool
    {
        Gate::forUser($user)->authorize('delete', $monitoringReport);

        return DB::transaction(function () use ($user, $monitoringReport): bool {
            $lockedReport = MonitoringReport::query()->lockForUpdate()->find($monitoringReport->id);

            if (! $lockedReport instanceof MonitoringReport) {
                return false;
            }

            $lockedReport->deleteFile();
            $lockedReport->delete();

            $this->audit(ActivityLogAdminEvent::MonitoringReportDeleted, $user, $lockedReport);

            return true;
        });
    }

    /**
     * Whether the target exists, or is absent in a report that covers everything.
     */
    private function acceptsTarget(?MonitoringTargetType $monitoringTargetType, ?string $targetKey): bool
    {
        if (! $monitoringTargetType instanceof MonitoringTargetType || $targetKey === null) {
            return ! $monitoringTargetType instanceof MonitoringTargetType && $targetKey === null;
        }

        return match ($monitoringTargetType) {
            MonitoringTargetType::HealthCheck => ViewHealthCheck::isRegisteredCheck($targetKey),
            MonitoringTargetType::ScheduledTask => MonitoredScheduledTask::query()->where('name', $targetKey)->exists(),
        };
    }

    /**
     * Locks the account, so that two requests at the same time cannot both take the last place.
     */
    private function assertMayWaitForAnother(User $user): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $pendingCount = MonitoringReport::query()
            ->where('requested_by_user_id', $user->id)
            ->where('status', MonitoringReportStatus::Pending)
            ->count();

        throw_if($pendingCount >= self::MAX_PENDING, MonitoringReportRejectedException::tooManyPending($pendingCount));
    }

    /**
     * The name of the downloaded file: what the report is about and its date.
     */
    private function fileName(MonitoringReport $monitoringReport): string
    {
        return Str::slug($monitoringReport->name().' '.$monitoringReport->generated_at?->toDateString())
            .'.'.$monitoringReport->format->extension();
    }

    private function audit(ActivityLogAdminEvent $activityLogAdminEvent, User $user, MonitoringReport $monitoringReport): void
    {
        $this->activityLogger->record($activityLogAdminEvent, causer: $user, properties: [
            'report_id' => $monitoringReport->id,
            'type' => $monitoringReport->type->value,
            'target' => $monitoringReport->target_key,
            'period_days' => $monitoringReport->period_days,
        ]);
    }
}
