<?php

declare(strict_types=1);

namespace App\Modules\Admin\Console\Commands;

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Services\MonitoringIncidentNotifier;
use App\Modules\Admin\Services\MonitoringIncidentTracker;
use App\Modules\Admin\Services\MonitoringStateReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use PDOException;

/**
 * Bring the monitoring incidents up to date with the stored state of the health checks and scheduled tasks, and
 * send the notices that are missing. It can run at any time and as often as needed.
 *
 * The incidents live in the database, so while it does not answer there is no incident to announce: a fixed notice
 * says so instead. Two runs that block each other are not that case; the next run does what this one could not.
 */
#[Description('Opens, updates and closes the monitoring incidents, and sends their notices.')]
#[Signature('monitoring:sync-incidents')]
class SyncMonitoringIncidentsCommand extends Command
{
    public function handle(
        MonitoringStateReader $monitoringStateReader,
        MonitoringIncidentTracker $monitoringIncidentTracker,
        MonitoringIncidentNotifier $monitoringIncidentNotifier,
        ConcurrencyErrorDetector $concurrencyErrorDetector,
    ): int {
        try {
            $states = $monitoringStateReader->read();

            $monitoringIncidentTracker->apply($states, MonitoringIncidentKind::Failure);
            $monitoringIncidentTracker->closeRemovedTargets($states);
            $monitoringIncidentNotifier->notifyPending();
        } catch (PDOException $pdoException) {
            report($pdoException);

            if (! $concurrencyErrorDetector->causedByConcurrencyError($pdoException)) {
                $monitoringIncidentNotifier->notifyUnavailable();
            }

            $this->error('The monitoring incidents could not be synced: the database failed.');

            return self::FAILURE;
        }

        $this->info('The monitoring incidents are up to date.');

        return self::SUCCESS;
    }
}
