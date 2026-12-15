<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\HtmlString;
use Override;

/**
 * A line of the jobs the queue processed per minute at each snapshot `horizon:snapshot` saves every five minutes, in
 * the dashboard's style, from `QueueMetrics::throughputSeries()`. Horizon keeps the last snapshots only
 * (`horizon.metrics.trim_snapshots.queue`), so the line covers a few hours. Without snapshots, or when Horizon's Redis
 * does not answer, it shows its empty state.
 */
class QueueThroughputChart extends ChartWidget
{
    use HasDashboardHeadingIcon;

    private const string LINE_COLOR = '#0ea5e9';

    private const string TIME_FORMAT = 'H:i';

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected ?string $maxHeight = '280px';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/monitoring.queue.throughput_chart.heading'),
            Heroicon::OutlinedBolt,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/monitoring.queue.throughput_chart.description');
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/monitoring.queue.throughput_chart.empty');
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<float>, borderColor: string, backgroundColor: string}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $throughputSeries = resolve(QueueMetrics::class)->throughputSeries();

        if ($throughputSeries === []) {
            return [];
        }

        return [
            'datasets' => [[
                'label' => TranslatedText::of('admin/monitoring.queue.throughput_chart.dataset'),
                'data' => array_column($throughputSeries, 'jobsPerMinute'),
                'borderColor' => self::LINE_COLOR,
                'backgroundColor' => self::LINE_COLOR,
            ]],
            'labels' => array_map(
                static fn (array $point): string => $point['at']->setTimezone(config()->string('app.timezone'))->format(self::TIME_FORMAT),
                $throughputSeries,
            ),
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
