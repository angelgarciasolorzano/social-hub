<?php

declare(strict_types=1);

namespace App\Modules\Admin\Console\Commands;

use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Services\MonitoringAnomalyDetector;
use App\Modules\Admin\Services\MonitoringIncidentTracker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Open and close the incidents of the anomalies: scheduled tasks much slower than usual and tables that grow much
 * faster than before. They are apart from the failures of the same task or check. It sends nothing:
 * `monitoring:sync-incidents` announces the changes on its next run.
 */
#[Description('Looks for scheduled tasks much slower than usual and tables that grow too fast.')]
#[Signature('monitoring:detect-anomalies')]
class DetectMonitoringAnomaliesCommand extends Command
{
    public function handle(MonitoringAnomalyDetector $monitoringAnomalyDetector, MonitoringIncidentTracker $monitoringIncidentTracker): int
    {
        $states = $monitoringAnomalyDetector->detect();

        $monitoringIncidentTracker->apply($states, MonitoringIncidentKind::Anomaly);

        $anomalies = array_filter($states, static fn (MonitoringStateData $monitoringStateData): bool => $monitoringStateData->state === MonitoringState::Warning);

        $this->info(\sprintf('Found %d anomalies.', \count($anomalies)));

        foreach ($anomalies as $anomaly) {
            $this->line(\sprintf('%s: %s', $anomaly->targetKey, $anomaly->message ?? ''));
        }

        return self::SUCCESS;
    }
}
