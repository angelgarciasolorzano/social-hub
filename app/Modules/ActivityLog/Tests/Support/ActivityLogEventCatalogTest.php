<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Contracts\ActivityLogEvent;
use App\Modules\ActivityLog\Enums\ActivityLogName;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAuthEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogLikeEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogTrustedDeviceEvent;
use App\Modules\ActivityLog\Support\ActivityLogEventCatalog;

it('finds the cataloged event behind a stored event value', function (): void {
    expect(ActivityLogEventCatalog::find('auth.password_updated'))->toBe(ActivityLogAuthEvent::PasswordUpdated)
        ->and(ActivityLogEventCatalog::find('admin.backup_created'))->toBe(ActivityLogAdminEvent::BackupCreated)
        ->and(ActivityLogEventCatalog::find('admin.backup_downloaded'))->toBe(ActivityLogAdminEvent::BackupDownloaded)
        ->and(ActivityLogEventCatalog::find('admin.scheduled_task_run_manually'))->toBe(ActivityLogAdminEvent::ScheduledTaskRunManually)
        ->and(ActivityLogEventCatalog::find('admin.failed_job_retried'))->toBe(ActivityLogAdminEvent::FailedJobRetried)
        ->and(ActivityLogEventCatalog::find('admin.failed_job_forgotten'))->toBe(ActivityLogAdminEvent::FailedJobForgotten)
        ->and(ActivityLogEventCatalog::find('legacy.unknown'))->toBeNull();
});

it('labels a stored event with its readable name', function (): void {
    expect(ActivityLogEventCatalog::label('auth.password_updated'))->toBe('Password Updated')
        ->and(ActivityLogEventCatalog::label('admin.role_permission_granted'))->toBe('Role Permission Granted')
        ->and(ActivityLogEventCatalog::label('admin.backup_created'))->toBe('Backup Created')
        ->and(ActivityLogEventCatalog::label('admin.backup_downloaded'))->toBe('Backup Downloaded')
        ->and(ActivityLogEventCatalog::label('admin.scheduled_task_run_manually'))->toBe('Scheduled Task Run Manually')
        ->and(ActivityLogEventCatalog::label('admin.failed_job_retried'))->toBe('Failed Job Retried')
        ->and(ActivityLogEventCatalog::label('admin.failed_job_forgotten'))->toBe('Failed Job Discarded')
        ->and(ActivityLogEventCatalog::label(ActivityLogLikeEvent::Added->value))->toBe('Like Added')
        ->and(ActivityLogEventCatalog::label(ActivityLogTrustedDeviceEvent::Created->value))->toBe('Trusted Device Added')
        ->and(ActivityLogEventCatalog::label(ActivityLogTrustedDeviceEvent::Renamed->value))->toBe('Trusted Device Renamed')
        ->and(ActivityLogEventCatalog::label(ActivityLogTrustedDeviceEvent::Reactivated->value))->toBe('Trusted Device Reactivated');
});

it('catalogs the monitoring events in both languages', function (
    ActivityLogAdminEvent $activityLogAdminEvent,
    string $storedValue,
    string $englishLabel,
    string $spanishLabel,
): void {
    expect(ActivityLogEventCatalog::find($storedValue))->toBe($activityLogAdminEvent)
        ->and(ActivityLogEventCatalog::label($storedValue))->toBe($englishLabel);

    app()->setLocale('es');

    expect(ActivityLogEventCatalog::label($storedValue))->toBe($spanishLabel);
})->with([
    [ActivityLogAdminEvent::MonitoringIncidentAcknowledged, 'admin.monitoring_incident_acknowledged', 'Monitoring Incident Acknowledged', 'Incidente de monitoreo tomado'],
    [ActivityLogAdminEvent::MonitoringIncidentResolved, 'admin.monitoring_incident_resolved', 'Monitoring Incident Resolved', 'Incidente de monitoreo resuelto'],
    [ActivityLogAdminEvent::MonitoringIncidentNoteAdded, 'admin.monitoring_incident_note_added', 'Monitoring Incident Note Added', 'Nota agregada a un incidente de monitoreo'],
    [ActivityLogAdminEvent::MonitoringTargetSilenced, 'admin.monitoring_target_silenced', 'Monitoring Notices Silenced', 'Avisos de monitoreo silenciados'],
    [ActivityLogAdminEvent::MonitoringTargetUnsilenced, 'admin.monitoring_target_unsilenced', 'Monitoring Notices Resumed', 'Avisos de monitoreo reactivados'],
    [ActivityLogAdminEvent::MonitoringSeverityChanged, 'admin.monitoring_severity_changed', 'Monitoring Severity Changed', 'Gravedad de monitoreo cambiada'],
    [ActivityLogAdminEvent::MonitoringReportRequested, 'admin.monitoring_report_requested', 'Monitoring Report Requested', 'Reporte de monitoreo pedido'],
    [ActivityLogAdminEvent::MonitoringReportDownloaded, 'admin.monitoring_report_downloaded', 'Monitoring Report Downloaded', 'Reporte de monitoreo descargado'],
    [ActivityLogAdminEvent::MonitoringReportDeleted, 'admin.monitoring_report_deleted', 'Monitoring Report Deleted', 'Reporte de monitoreo eliminado'],
]);

it('falls back to the raw value for an event that is no longer cataloged', function (): void {
    expect(ActivityLogEventCatalog::label('legacy.unknown'))->toBe('legacy.unknown');
});

it('labels a stored log and falls back for an unknown one', function (): void {
    expect(ActivityLogEventCatalog::logLabel('trusted_devices'))->toBe('Trusted Devices')
        ->and(ActivityLogEventCatalog::logLabel('legacy'))->toBe('legacy');
});

it('offers one event option per cataloged event, grouped by log', function (): void {
    $eventOptions = ActivityLogEventCatalog::eventOptions();
    $catalogedEventCount = array_sum(array_map(
        fn (string $enumClass): int => count($enumClass::cases()),
        ActivityLogEvent::ENUMS,
    ));

    expect(array_keys($eventOptions))->toEqualCanonicalizing(array_values(ActivityLogEventCatalog::logOptions()))
        ->and(array_sum(array_map(count(...), $eventOptions)))->toBe($catalogedEventCount)
        ->and($eventOptions['Auth']['auth.login'])->toBe('User Logged In')
        ->and($eventOptions['Likes']['likes.added'])->toBe('Like Added')
        ->and($eventOptions['Trusted Devices']['trusted_devices.renamed'])->toBe('Trusted Device Renamed')
        ->and($eventOptions['Admin']['admin.backup_created'])->toBe('Backup Created')
        ->and($eventOptions['Admin']['admin.backup_downloaded'])->toBe('Backup Downloaded');
});

it('offers one log option per log', function (): void {
    expect(ActivityLogEventCatalog::logOptions())->toHaveSameSize(ActivityLogName::cases())
        ->toHaveKey('trusted_devices', 'Trusted Devices');
});

it('labels events and logs in Spanish', function (): void {
    app()->setLocale('es');

    $eventOptions = ActivityLogEventCatalog::eventOptions();

    expect(ActivityLogEventCatalog::label('auth.login'))->toBe('Inicio de sesión')
        ->and(ActivityLogEventCatalog::label(ActivityLogTrustedDeviceEvent::Created->value))->toBe('Dispositivo de confianza agregado')
        ->and(ActivityLogEventCatalog::logLabel('trusted_devices'))->toBe('Dispositivos de confianza')
        ->and(ActivityLogEventCatalog::logOptions())->toHaveKey('admin', 'Administración')
        ->and($eventOptions['Autenticación']['auth.login'])->toBe('Inicio de sesión')
        ->and($eventOptions['Administración']['admin.backup_created'])->toBe('Respaldo creado')
        ->and($eventOptions['Administración']['admin.scheduled_task_run_manually'])->toBe('Tarea programada ejecutada manualmente')
        ->and($eventOptions['Administración']['admin.failed_job_retried'])->toBe('Trabajo fallido reintentado')
        ->and($eventOptions['Administración']['admin.failed_job_forgotten'])->toBe('Trabajo fallido descartado')
        ->and(ActivityLogEventCatalog::label('legacy.unknown'))->toBe('legacy.unknown');
});

it('keeps the English names when a language has no translations at all', function (): void {
    app()->setLocale('xx');
    resolve('translator')->setFallback('xx');

    expect(ActivityLogEventCatalog::label('auth.password_updated'))->toBe('Password Updated')
        ->and(ActivityLogEventCatalog::label(ActivityLogLikeEvent::Added->value))->toBe('Like Added')
        ->and(ActivityLogEventCatalog::logLabel('trusted_devices'))->toBe('Trusted Devices');
});
