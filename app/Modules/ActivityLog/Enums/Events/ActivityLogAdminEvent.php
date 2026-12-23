<?php

declare(strict_types=1);

namespace App\Modules\ActivityLog\Enums\Events;

use App\Modules\ActivityLog\Contracts\ActivityLogEvent;
use App\Modules\ActivityLog\Enums\ActivityLogName;

enum ActivityLogAdminEvent: string implements ActivityLogEvent
{
    case RoleGranted = 'admin.role_granted';

    case RoleRevoked = 'admin.role_revoked';

    case RolePermissionGranted = 'admin.role_permission_granted';

    case RolePermissionRevoked = 'admin.role_permission_revoked';

    case RoleCreated = 'admin.role_created';

    case RoleUpdated = 'admin.role_updated';

    case RoleDuplicated = 'admin.role_duplicated';

    case RoleDeleted = 'admin.role_deleted';

    case AdminBootstrapped = 'admin.bootstrapped';

    case InvitationIssued = 'admin.invitation_issued';

    case InvitationAccepted = 'admin.invitation_accepted';

    case BackupCreated = 'admin.backup_created';

    case BackupDownloaded = 'admin.backup_downloaded';

    case ScheduledTaskRunManually = 'admin.scheduled_task_run_manually';

    case HealthChecksRun = 'admin.health_checks_run';

    case FailedJobRetried = 'admin.failed_job_retried';

    case FailedJobForgotten = 'admin.failed_job_forgotten';

    case MonitoringIncidentAcknowledged = 'admin.monitoring_incident_acknowledged';

    case MonitoringIncidentResolved = 'admin.monitoring_incident_resolved';

    case MonitoringIncidentNoteAdded = 'admin.monitoring_incident_note_added';

    case MonitoringTargetSilenced = 'admin.monitoring_target_silenced';

    case MonitoringTargetUnsilenced = 'admin.monitoring_target_unsilenced';

    case MonitoringSeverityChanged = 'admin.monitoring_severity_changed';

    case MonitoringReportRequested = 'admin.monitoring_report_requested';

    case MonitoringReportDownloaded = 'admin.monitoring_report_downloaded';

    case MonitoringReportDeleted = 'admin.monitoring_report_deleted';

    case AccountSuspended = 'admin.account_suspended';

    case AccountReactivated = 'admin.account_reactivated';

    case AnnouncementCreated = 'admin.announcement_created';

    case AnnouncementUpdated = 'admin.announcement_updated';

    case AnnouncementUnpublished = 'admin.announcement_unpublished';

    case AnnouncementDuplicated = 'admin.announcement_duplicated';

    case AnnouncementDeleted = 'admin.announcement_deleted';

    case AnnouncementSubmitted = 'admin.announcement_submitted';

    case AnnouncementApproved = 'admin.announcement_approved';

    case AnnouncementRejected = 'admin.announcement_rejected';

    public function eventName(): string
    {
        return $this->value;
    }

    public function logName(): ActivityLogName
    {
        return ActivityLogName::Admin;
    }
}
