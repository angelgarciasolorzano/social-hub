<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Pages;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\Queue\Actions\ForgetFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\Actions\RetryFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\Queue\Tables\FailedJobsTable;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobPayloadReader;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Override;

/**
 * @phpstan-type DetailRow array{label: string, value: string, monospace: bool}
 *
 * The detail page of one failed job, at `/admin/queue/failed/{uuid}`: where it ran, how often it was tried and the
 * limits it ran with, read by `FailedJobPayloadReader`, then its error with the full stack trace. The job's own data
 * is never shown. "Retry" and "Discard" are in the header; after either, the failure no longer exists, so the page
 * goes back to the queue. It is reached from the failed jobs table, not from the navigation. The uuid is locked and
 * must belong to a stored failure, so a request cannot point the page elsewhere.
 */
class ViewFailedJob extends Page
{
    #[Override]
    protected static ?string $slug = 'queue/failed';

    #[Override]
    protected static bool $shouldRegisterNavigation = false;

    #[Override]
    protected string $view = 'admin::filament.queue.view-failed-job';

    #[Locked]
    public string $uuid;

    #[Override]
    public static function getRoutePath(Panel $panel): string
    {
        return '/queue/failed/{job}';
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function mount(string $job): void
    {
        abort_unless(Str::isUuid($job) && FailedJob::query()->where('uuid', $job)->exists(), 404);

        $this->uuid = $job;
    }

    #[Override]
    public function getTitle(): string
    {
        return FailedJobsTable::jobLabel($this->failedJob());
    }

    /**
     * @return array<int|string, string>
     */
    #[Override]
    public function getBreadcrumbs(): array
    {
        return [
            QueueMonitor::getUrl() => TranslatedText::of('admin/monitoring.queue.navigation_label'),
            TranslatedText::of('admin/monitoring.queue.detail.breadcrumb'),
        ];
    }

    /**
     * The job's details that are safe to show, as label and value, in the order the page lists them.
     *
     * @return list<DetailRow>
     */
    public function details(): array
    {
        $failedJobDetailsData = resolve(FailedJobPayloadReader::class)->read($this->failedJob());

        return [
            $this->row('job', $failedJobDetailsData->jobName ?? TranslatedText::of('admin/monitoring.queue.unknown_job'), monospace: true),
            $this->row('uuid', $failedJobDetailsData->uuid, monospace: true),
            $this->row('queue', $failedJobDetailsData->queue),
            $this->row('connection', $failedJobDetailsData->connection),
            $this->row('failed_at', $this->moment($failedJobDetailsData->failedAt)),
            $this->row('pushed_at', $this->moment($failedJobDetailsData->pushedAt)),
            $this->row('attempts', $this->text($failedJobDetailsData->attempts)),
            $this->row('max_tries', $this->text($failedJobDetailsData->maxTries)),
            $this->row('max_exceptions', $this->text($failedJobDetailsData->maxExceptions)),
            $this->row('timeout', $failedJobDetailsData->timeout === null ? null : TranslatedText::of('admin/monitoring.queue.seconds', ['seconds' => $failedJobDetailsData->timeout])),
            $this->row('backoff', $failedJobDetailsData->backoff === null ? null : TranslatedText::of('admin/monitoring.queue.seconds', ['seconds' => str_replace(',', ', ', $failedJobDetailsData->backoff)])),
            $this->row('retry_until', $this->moment($failedJobDetailsData->retryUntil)),
            $this->row('handler', $failedJobDetailsData->handler, monospace: true),
        ];
    }

    /**
     * The first line of the error and the full text Laravel stored, with its stack trace.
     *
     * @return array{message: string, trace: string}
     */
    public function error(): array
    {
        $failedJob = $this->failedJob();

        return [
            'message' => $failedJob->exceptionMessage(),
            'trace' => $failedJob->exception,
        ];
    }

    /**
     * @return array<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RetryFailedJobAction::make()
                ->record(fn (): FailedJob => $this->failedJob())
                ->after(fn () => $this->returnToQueueWhenGone()),
            ForgetFailedJobAction::make()
                ->record(fn (): FailedJob => $this->failedJob())
                ->after(fn () => $this->returnToQueueWhenGone()),
        ];
    }

    /**
     * Go back to the queue once the failure was retried or discarded; stay when it still exists.
     */
    private function returnToQueueWhenGone(): void
    {
        if (! FailedJob::query()->where('uuid', $this->uuid)->exists()) {
            $this->redirect(QueueMonitor::getUrl());
        }
    }

    private function failedJob(): FailedJob
    {
        return FailedJob::query()->where('uuid', $this->uuid)->firstOrFail();
    }

    /**
     * @return DetailRow
     */
    private function row(string $field, ?string $value, bool $monospace = false): array
    {
        return [
            'label' => TranslatedText::of("admin/monitoring.queue.detail.fields.{$field}"),
            'value' => $value ?? TranslatedText::of('admin/monitoring.queue.detail.not_set'),
            'monospace' => $monospace && $value !== null,
        ];
    }

    private function moment(?CarbonImmutable $moment): ?string
    {
        if (! $moment instanceof CarbonImmutable) {
            return null;
        }

        $localMoment = $moment->setTimezone(config()->string('app.timezone'));

        return $localMoment->translatedFormat(TranslatedText::of('admin/monitoring.queue.date_format')).' ('.$localMoment->diffForHumans().')';
    }

    private function text(?int $number): ?string
    {
        return $number === null ? null : (string) $number;
    }
}
