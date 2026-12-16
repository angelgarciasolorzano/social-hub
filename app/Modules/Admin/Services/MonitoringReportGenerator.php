<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Generates the file of a monitoring report that was asked for, stores it and marks the report as ready. Only this
 * class stores those files.
 */
final readonly class MonitoringReportGenerator
{
    /**
     * The folder of the files in their disk.
     */
    public const string DIRECTORY = 'monitoring-reports';

    public function __construct(
        private SystemReportBuilder $systemReportBuilder,
        private ScheduledTaskReportBuilder $scheduledTaskReportBuilder,
        private HealthCheckReportBuilder $healthCheckReportBuilder,
        private IncidentsReportBuilder $incidentsReportBuilder,
        private PdfReportRenderer $pdfReportRenderer,
    ) {}

    /**
     * Returns false when the report was deleted in the meantime: its file is not kept then. On a failure the report
     * stays as it was, for the caller to mark it.
     *
     * @throws Throwable
     */
    public function generate(MonitoringReport $monitoringReport): bool
    {
        $content = $this->content($monitoringReport);

        $diskName = Config::string('module.admin_monitoring.reports.disk');
        $path = self::DIRECTORY.'/'.Str::uuid()->toString().'.'.$monitoringReport->format->extension();

        throw_unless(
            Storage::disk($diskName)->put($path, $content),
            RuntimeException::class,
            "The file of the monitoring report {$monitoringReport->id} could not be stored.",
        );

        if (! $this->markAsReady($monitoringReport, $diskName, $path, \strlen($content))) {
            Storage::disk($diskName)->delete($path);

            return false;
        }

        $monitoringReport->refresh();

        return true;
    }

    /**
     * The PDF in the language of the report. The current language returns to what it was, even on a failure.
     */
    private function content(MonitoringReport $monitoringReport): string
    {
        $previousLocale = App::getLocale();
        App::setLocale($monitoringReport->locale->value);

        try {
            return $this->pdfReportRenderer->render($this->document($monitoringReport));
        } finally {
            App::setLocale($previousLocale);
        }
    }

    private function document(MonitoringReport $monitoringReport): ReportDocumentData
    {
        $days = $monitoringReport->period_days;
        $generatedBy = $monitoringReport->requestedBy?->name;

        return match ($monitoringReport->type) {
            MonitoringReportType::System => $this->systemReportBuilder->build($days, $generatedBy),
            MonitoringReportType::Incidents => $this->incidentsReportBuilder->build($days, $generatedBy),
            MonitoringReportType::ScheduledTask => $this->scheduledTaskReportBuilder->build($this->scheduledTask($monitoringReport), $days, $generatedBy),
            MonitoringReportType::HealthCheck => $this->healthCheckReportBuilder->build($this->checkName($monitoringReport), $days, $generatedBy),
        };
    }

    private function scheduledTask(MonitoringReport $monitoringReport): MonitoredScheduledTask
    {
        $monitoredScheduledTask = MonitoredScheduledTask::query()->firstWhere('name', $monitoringReport->target_key);

        throw_if(
            $monitoredScheduledTask === null,
            RuntimeException::class,
            "The scheduled task \"{$monitoringReport->target_key}\" of the monitoring report {$monitoringReport->id} no longer exists.",
        );

        return $monitoredScheduledTask;
    }

    private function checkName(MonitoringReport $monitoringReport): string
    {
        $checkName = (string) $monitoringReport->target_key;

        throw_unless(
            ViewHealthCheck::isRegisteredCheck($checkName),
            RuntimeException::class,
            "The health check \"{$checkName}\" of the monitoring report {$monitoringReport->id} no longer exists.",
        );

        return $checkName;
    }

    /**
     * Writes straight to the table, to know whether the report is still there.
     */
    private function markAsReady(MonitoringReport $monitoringReport, string $diskName, string $path, int $size): bool
    {
        return MonitoringReport::query()->whereKey($monitoringReport->id)->update([
            'status' => MonitoringReportStatus::Ready,
            'disk' => $diskName,
            'path' => $path,
            'size' => $size,
            'generated_at' => CarbonImmutable::now(),
        ]) > 0;
    }
}
