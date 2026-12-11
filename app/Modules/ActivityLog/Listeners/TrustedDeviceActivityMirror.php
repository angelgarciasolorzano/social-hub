<?php

declare(strict_types=1);

namespace App\Modules\ActivityLog\Listeners;

use App\Modules\ActivityLog\Enums\Events\ActivityLogTrustedDeviceEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;
use App\Modules\Auth\Modules\TrustedDevice\Events\TrustedDeviceEventRecorded;

final readonly class TrustedDeviceActivityMirror
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(TrustedDeviceEventRecorded $trustedDeviceEventRecorded): void
    {
        $this->activityLogger->record(
            $this->activityLogEvent($trustedDeviceEventRecorded->trustedDeviceEvent->action),
            $trustedDeviceEventRecorded->trustedDeviceEvent,
            $trustedDeviceEventRecorded->user,
        );
    }

    private function activityLogEvent(TrustedDeviceAction $trustedDeviceAction): ActivityLogTrustedDeviceEvent
    {
        return match ($trustedDeviceAction) {
            TrustedDeviceAction::Created => ActivityLogTrustedDeviceEvent::Created,
            TrustedDeviceAction::Renewed => ActivityLogTrustedDeviceEvent::Renewed,
            TrustedDeviceAction::Renamed => ActivityLogTrustedDeviceEvent::Renamed,
            TrustedDeviceAction::Revoked => ActivityLogTrustedDeviceEvent::Revoked,
            TrustedDeviceAction::RevokedAll => ActivityLogTrustedDeviceEvent::RevokedAll,
            TrustedDeviceAction::Reactivated => ActivityLogTrustedDeviceEvent::Reactivated,
        };
    }
}
