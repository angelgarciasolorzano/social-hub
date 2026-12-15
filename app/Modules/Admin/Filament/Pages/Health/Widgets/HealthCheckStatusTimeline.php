<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use Override;

/**
 * The status changes of one health check over the last 7 days, newest first: each period with its status, when it
 * started, how long it lasted (or that it is ongoing) and its first run's message in the panel's language. Every
 * period comes from `HealthCheckHistory::statusChanges()`. The check's name is locked.
 *
 * @phpstan-import-type StatusPeriod from HealthCheckHistory
 *
 * @phpstan-type TimelineEntry array{
 *     status: string,
 *     startedAt: string,
 *     startedAgo: string,
 *     duration: string|null,
 *     message: string|null,
 * }
 */
class HealthCheckStatusTimeline extends Widget
{
    /**
     * The days of history the timeline shows.
     */
    public const int DAYS = 7;

    /**
     * The most periods the timeline shows.
     */
    public const int LIMIT = 50;

    /**
     * The most units a duration is written with, as in '2 hours 5 minutes'.
     */
    private const int DURATION_PARTS = 2;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.health.health-check-status-timeline';

    #[Locked]
    public string $checkName;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The periods, newest first, ready to print; the duration is null for the ongoing one.
     *
     * @return list<TimelineEntry>
     */
    public function getEntries(): array
    {
        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');

        return array_map(
            static function (array $statusPeriod) use ($dateFormat): array {
                /** @var StatusPeriod $statusPeriod */
                $startedAt = $statusPeriod['startedAt'];
                $endedAt = $statusPeriod['endedAt'];
                $message = $statusPeriod['message'] === null ? '' : HealthCheckResults::translatedText('messages', $statusPeriod['message']);

                return [
                    'status' => $statusPeriod['status'],
                    'startedAt' => $startedAt->translatedFormat($dateFormat),
                    'startedAgo' => $startedAt->diffForHumans(),
                    'duration' => $endedAt instanceof CarbonImmutable
                        ? $endedAt->diffForHumans($startedAt, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => self::DURATION_PARTS])
                        : null,
                    'message' => $message === '' ? null : $message,
                ];
            },
            resolve(HealthCheckHistory::class)->statusChanges($this->checkName, self::DAYS, self::LIMIT),
        );
    }
}
