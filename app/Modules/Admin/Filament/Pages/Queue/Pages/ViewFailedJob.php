<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Pages;

use App\Modules\Admin\Data\FailedJobDetailsData;
use App\Modules\Admin\Data\FailedJobErrorData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\Queue\Actions\ForgetFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\Actions\RetryFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\Queue\Tables\FailedJobsTable;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobErrorReader;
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
 * @phpstan-type Diagnosis array{exceptionClass: string, message: string, place: string|null, outlook: string|null, retry: string|null}
 *
 * The detail page of one failed job, at `/admin/queue/failed/{uuid}`. It opens with the diagnosis: what failed, where
 * in the application's code and what retrying can do. Then the job's safe data in three groups, read by
 * `FailedJobPayloadReader`, and the full stack trace, folded. The job's own data and the server's paths are never
 * shown. "Retry" and "Discard" are in the header; after either, the failure no longer exists, so the page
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

    /**
     * The failure and its safe details, read once per request.
     */
    private ?FailedJob $failedJob = null;

    private ?FailedJobDetailsData $failedJobDetails = null;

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
            QueueMonitor::getUrl() => TranslatedText::of('admin/queue.navigation_label'),
            TranslatedText::of('admin/queue.detail.breadcrumb'),
        ];
    }

    /**
     * What failed, where in the application's code, and what retrying can do, read by `FailedJobErrorReader`. A
     * missing class or place gives its "unknown" text; the place is relative to the project root.
     *
     * @return Diagnosis
     */
    public function diagnosis(): array
    {
        $failedJobDetailsData = $this->failedJobDetails();
        $failedJobErrorData = resolve(FailedJobErrorReader::class)->read($this->failedJob(), $failedJobDetailsData);

        return [
            'exceptionClass' => $failedJobErrorData->exceptionClass ?? TranslatedText::of('admin/queue.detail.diagnosis.unknown_exception'),
            'message' => $failedJobErrorData->message,
            'place' => $failedJobErrorData->file === null ? null : $failedJobErrorData->file.':'.$failedJobErrorData->line,
            'outlook' => $this->outlookText($failedJobErrorData->retryOutlook, $failedJobDetailsData),
            'retry' => $failedJobErrorData->retryOutlook === FailedJobErrorData::OUTLOOK_EXPIRED
                ? null
                : TranslatedText::of('admin/queue.detail.diagnosis.retry', ['queue' => $failedJobDetailsData->queue]),
        ];
    }

    /**
     * The job's details that are safe to show, in three groups: where and when it ran, its attempts and limits, and
     * what identifies it.
     *
     * @return list<array{label: string, rows: list<DetailRow>}>
     */
    public function dataGroups(): array
    {
        $failedJobDetailsData = $this->failedJobDetails();

        return [
            $this->group('execution', [
                $this->row('queue', $failedJobDetailsData->queue),
                $this->row('connection', $failedJobDetailsData->connection),
                $this->row('pushed_at', $this->moment($failedJobDetailsData->pushedAt)),
                $this->row('failed_at', $this->moment($failedJobDetailsData->failedAt)),
            ]),
            $this->group('attempts', [
                $this->row('attempts', $this->attempts($failedJobDetailsData)),
                $this->row('max_exceptions', $this->text($failedJobDetailsData->maxExceptions)),
                $this->row('timeout', $failedJobDetailsData->timeout === null ? null : TranslatedText::of('admin/queue.seconds', ['seconds' => $failedJobDetailsData->timeout])),
                $this->row('backoff', $failedJobDetailsData->backoff === null ? null : TranslatedText::of('admin/queue.seconds', ['seconds' => str_replace(',', ', ', $failedJobDetailsData->backoff)])),
                $this->row('retry_until', $this->moment($failedJobDetailsData->retryUntil)),
            ]),
            $this->group('identifier', [
                $this->row('job', $failedJobDetailsData->jobName ?? TranslatedText::of('admin/queue.unknown_job'), monospace: true),
                $this->row('uuid', $failedJobDetailsData->uuid, monospace: true),
                $this->row('handler', $failedJobDetailsData->handler, monospace: true),
            ]),
        ];
    }

    /**
     * The full text Laravel stored for the error, with its stack trace.
     */
    public function trace(): string
    {
        return $this->failedJob()->exception;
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
        return $this->failedJob ??= FailedJob::query()->where('uuid', $this->uuid)->firstOrFail();
    }

    private function failedJobDetails(): FailedJobDetailsData
    {
        return $this->failedJobDetails ??= resolve(FailedJobPayloadReader::class)->read($this->failedJob());
    }

    /**
     * Why retrying may or may not help, or null when the payload does not tell.
     *
     * @param  FailedJobErrorData::OUTLOOK_*|null  $retryOutlook
     */
    private function outlookText(?string $retryOutlook, FailedJobDetailsData $failedJobDetailsData): ?string
    {
        return match ($retryOutlook) {
            FailedJobErrorData::OUTLOOK_EXPIRED => TranslatedText::of('admin/queue.detail.diagnosis.expired', [
                'date' => (string) $this->moment($failedJobDetailsData->retryUntil),
            ]),
            FailedJobErrorData::OUTLOOK_EXHAUSTED => trans_choice('admin/queue.detail.diagnosis.exhausted', (int) $failedJobDetailsData->attempts, [
                'count' => (int) $failedJobDetailsData->attempts,
            ]),
            FailedJobErrorData::OUTLOOK_FAILED_EARLY => TranslatedText::of('admin/queue.detail.diagnosis.failed_early', [
                'attempts' => (int) $failedJobDetailsData->attempts,
                'max' => (int) $failedJobDetailsData->maxTries,
            ]),
            default => null,
        };
    }

    /**
     * @param  list<DetailRow>  $rows
     * @return array{label: string, rows: list<DetailRow>}
     */
    private function group(string $group, array $rows): array
    {
        return ['label' => TranslatedText::of("admin/queue.detail.groups.{$group}"), 'rows' => $rows];
    }

    /**
     * The attempts made out of the maximum, or only the attempts when the job has no maximum.
     */
    private function attempts(FailedJobDetailsData $failedJobDetailsData): ?string
    {
        if ($failedJobDetailsData->attempts === null || $failedJobDetailsData->maxTries === null) {
            return $this->text($failedJobDetailsData->attempts);
        }

        return TranslatedText::of('admin/queue.detail.attempts_of', [
            'attempts' => $failedJobDetailsData->attempts,
            'max' => $failedJobDetailsData->maxTries,
        ]);
    }

    /**
     * @return DetailRow
     */
    private function row(string $field, ?string $value, bool $monospace = false): array
    {
        return [
            'label' => TranslatedText::of("admin/queue.detail.fields.{$field}"),
            'value' => $value ?? TranslatedText::of('admin/queue.detail.not_set'),
            'monospace' => $monospace && $value !== null,
        ];
    }

    private function moment(?CarbonImmutable $moment): ?string
    {
        if (! $moment instanceof CarbonImmutable) {
            return null;
        }

        $localMoment = $moment->setTimezone(config()->string('app.timezone'));

        return $localMoment->translatedFormat(TranslatedText::of('admin/queue.date_format')).' ('.$localMoment->diffForHumans().')';
    }

    private function text(?int $number): ?string
    {
        return $number === null ? null : (string) $number;
    }
}
