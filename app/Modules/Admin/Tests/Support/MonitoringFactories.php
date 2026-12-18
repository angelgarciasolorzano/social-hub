<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use App\Modules\Admin\Database\Factories\MonitoringIncidentEventFactory;
use App\Modules\Admin\Database\Factories\MonitoringIncidentFactory;
use App\Modules\Admin\Database\Factories\MonitoringReportFactory;
use App\Modules\Admin\Database\Factories\MonitoringTargetFactory;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Models\MonitoringTarget;

/**
 * The factories of the monitoring incidents and reports with their own type, so the tests can use their states.
 */
final class MonitoringFactories
{
    public static function target(): MonitoringTargetFactory
    {
        /** @var MonitoringTargetFactory $monitoringTargetFactory */
        $monitoringTargetFactory = MonitoringTarget::factory();

        return $monitoringTargetFactory;
    }

    public static function incident(): MonitoringIncidentFactory
    {
        /** @var MonitoringIncidentFactory $monitoringIncidentFactory */
        $monitoringIncidentFactory = MonitoringIncident::factory();

        return $monitoringIncidentFactory;
    }

    public static function event(): MonitoringIncidentEventFactory
    {
        /** @var MonitoringIncidentEventFactory $monitoringIncidentEventFactory */
        $monitoringIncidentEventFactory = MonitoringIncidentEvent::factory();

        return $monitoringIncidentEventFactory;
    }

    public static function report(): MonitoringReportFactory
    {
        /** @var MonitoringReportFactory $monitoringReportFactory */
        $monitoringReportFactory = MonitoringReport::factory();

        return $monitoringReportFactory;
    }
}
