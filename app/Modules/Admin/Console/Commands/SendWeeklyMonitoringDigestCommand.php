<?php

declare(strict_types=1);

namespace App\Modules\Admin\Console\Commands;

use App\Modules\Admin\Notifications\Monitoring\WeeklyMonitoringDigestNotification;
use App\Modules\Admin\Services\MonitoringNoticeSender;
use App\Modules\Admin\Services\MonitoringPeriodSummary;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Send the summary of the 7 full days before today by mail and to Slack: run on a Monday, the previous week from
 * Monday to Sunday. With the notices off or no channel configured there is nothing to send, which is not a failure.
 * When every channel fails the command fails, so the monitoring opens an incident for its task.
 */
#[Description('Sends the summary of the last 7 full days of monitoring by mail and to Slack.')]
#[Signature('monitoring:send-weekly-digest')]
class SendWeeklyMonitoringDigestCommand extends Command
{
    private const int DAYS = 7;

    public function handle(MonitoringNoticeSender $monitoringNoticeSender, MonitoringPeriodSummary $monitoringPeriodSummary): int
    {
        if (! $monitoringNoticeSender->isEnabled()) {
            $this->info('The weekly digest was not sent: the monitoring notices are off.');

            return self::SUCCESS;
        }

        $today = CarbonImmutable::today();
        $firstDay = $today->subDays(self::DAYS);
        $lastDay = $today->subDay();

        $weeklyMonitoringDigestNotification = new WeeklyMonitoringDigestNotification($monitoringPeriodSummary->between($firstDay, $lastDay));
        $channels = $weeklyMonitoringDigestNotification->via();

        if ($channels === []) {
            $this->info('The weekly digest was not sent: no channel is configured.');

            return self::SUCCESS;
        }

        if (! $monitoringNoticeSender->send($weeklyMonitoringDigestNotification, $channels, 'the weekly digest')) {
            $this->error('The weekly digest could not be sent through any channel.');

            return self::FAILURE;
        }

        $this->info(\sprintf('The weekly digest from %s to %s was sent.', $firstDay->toDateString(), $lastDay->toDateString()));

        return self::SUCCESS;
    }
}
