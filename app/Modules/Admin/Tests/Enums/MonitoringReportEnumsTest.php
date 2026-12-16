<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\User\Enums\PreferredLocale;

it('names every case in the current language', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);

    foreach ([
        'types' => MonitoringReportType::cases(),
        'formats' => MonitoringReportFormat::cases(),
        'statuses' => MonitoringReportStatus::cases(),
    ] as $group => $cases) {
        foreach ($cases as $case) {
            expect($case->label())->toBe(translatedTextIn($preferredLocale, "admin/monitoring.reports.{$group}.{$case->value}"));
        }
    }
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('offers 90 days to every report but the one of a task, whose history keeps 30', function (): void {
    expect(MonitoringReportType::ScheduledTask->periods())->toBe([7, 30])
        ->and(MonitoringReportType::System->periods())->toBe([7, 30, 90])
        ->and(MonitoringReportType::HealthCheck->periods())->toBe([7, 30, 90])
        ->and(MonitoringReportType::Incidents->periods())->toBe([7, 30, 90]);
});

it('asks for a target only in the reports of a task or a check', function (): void {
    expect(MonitoringReportType::ScheduledTask->targetType())->toBe(MonitoringTargetType::ScheduledTask)
        ->and(MonitoringReportType::HealthCheck->targetType())->toBe(MonitoringTargetType::HealthCheck)
        ->and(MonitoringReportType::System->targetType())->toBeNull()
        ->and(MonitoringReportType::Incidents->targetType())->toBeNull();
});

it('knows the extension and the MIME type of each format', function (): void {
    expect(MonitoringReportFormat::Pdf->extension())->toBe('pdf')
        ->and(MonitoringReportFormat::Pdf->mimeType())->toBe('application/pdf')
        ->and(MonitoringReportFormat::Docx->extension())->toBe('docx')
        ->and(MonitoringReportFormat::Docx->mimeType())->toBe('application/vnd.openxmlformats-officedocument.wordprocessingml.document');
});
