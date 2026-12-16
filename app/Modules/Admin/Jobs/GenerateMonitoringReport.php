<?php

declare(strict_types=1);

namespace App\Modules\Admin\Jobs;

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportGenerator;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\App;
use Throwable;

/**
 * Generates a monitoring report in the queue and tells whoever asked for it, in the panel's bell, how it ended. Its
 * timeout is longer than the ones of Chrome together and shorter than the ones of Horizon and the queue connection.
 */
#[DeleteWhenMissingModels]
#[FailOnTimeout]
#[Timeout(50)]
#[Tries(1)]
final class GenerateMonitoringReport implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly MonitoringReport $monitoringReport) {}

    /**
     * A failed report that is retried from the Queue page goes back to pending, so that it can fail again.
     */
    public function handle(MonitoringReportGenerator $monitoringReportGenerator): void
    {
        if ($this->monitoringReport->status === MonitoringReportStatus::Ready) {
            return;
        }

        $this->monitoringReport->update(['status' => MonitoringReportStatus::Pending]);

        if ($monitoringReportGenerator->generate($this->monitoringReport)) {
            $this->notifyRequester(MonitoringReportStatus::Ready);
        }
    }

    /**
     * Runs on an exception and on a timeout. The notice leaves the reason out: the exception is already reported.
     * A report that was deleted, or that was ready before something else failed, is left alone.
     */
    public function failed(?Throwable $throwable): void
    {
        $failedCount = MonitoringReport::query()
            ->whereKey($this->monitoringReport->id)
            ->where('status', MonitoringReportStatus::Pending)
            ->update(['status' => MonitoringReportStatus::Failed]);

        if ($failedCount > 0) {
            $this->notifyRequester(MonitoringReportStatus::Failed);
        }
    }

    /**
     * Does nothing when the account no longer exists.
     *
     * @param  MonitoringReportStatus::Ready|MonitoringReportStatus::Failed  $monitoringReportStatus
     */
    private function notifyRequester(MonitoringReportStatus $monitoringReportStatus): void
    {
        $requester = $this->monitoringReport->requestedBy()->first();

        if (! $requester instanceof User) {
            return;
        }

        $previousLocale = App::getLocale();
        App::setLocale($requester->preferred_locale->value);

        try {
            $this->notice($monitoringReportStatus)->sendToDatabase($requester);
        } finally {
            App::setLocale($previousLocale);
        }
    }

    private function notice(MonitoringReportStatus $monitoringReportStatus): Notification
    {
        $notification = Notification::make()
            ->title(TranslatedText::of("admin/monitoring.reports.notifications.{$monitoringReportStatus->value}.title"))
            ->body(TranslatedText::of("admin/monitoring.reports.notifications.{$monitoringReportStatus->value}.body", [
                'report' => $this->monitoringReport->name(),
                'format' => $this->monitoringReport->format->label(),
            ]))
            ->actions([
                Action::make('open')
                    ->label(TranslatedText::of('admin/monitoring.reports.notifications.open'))
                    ->button()
                    ->url(route('filament.admin.resources.monitoring-reports.index'))
                    ->markAsRead(),
            ]);

        return $monitoringReportStatus === MonitoringReportStatus::Ready ? $notification->success() : $notification->danger();
    }
}
