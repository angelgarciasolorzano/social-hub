<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\BuildsChartDateRanges;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\HtmlString;
use Override;

class RegistrationsChart extends ChartWidget
{
    use BuildsChartDateRanges;
    use FillsDashboardRows;
    use HasDashboardHeadingIcon;

    #[Override]
    public ?string $filter = self::FILTER_30_DAYS;

    #[Override]
    protected string $color = 'primary';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/dashboard.registrations_chart.heading'),
            Heroicon::OutlinedUserPlus,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/dashboard.registrations_chart.description');
    }

    #[Override]
    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/dashboard.registrations_chart.empty_heading');
    }

    #[Override]
    public function getEmptyStateDescription(): string
    {
        return TranslatedText::of('admin/dashboard.registrations_chart.empty_description');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminDashboardView->value);
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<int>}>, labels: list<string>}
     */
    protected function getData(): array
    {
        $range = $this->chartRange($this->filter);

        $registrationsByDate = User::query()
            ->toBase()
            ->whereBetween('created_at', [$range['start'], $range['end']], 'and')
            ->selectRaw('DATE(created_at) as registration_date, COUNT(*) as total')
            ->groupBy('registration_date')
            ->oldest('registration_date')
            ->pluck('total', 'registration_date');

        if ($registrationsByDate->isEmpty()) {
            return [];
        }

        $buckets = $this->chartBuckets($range['start'], $range['end'], $range['granularity']);

        return [
            'datasets' => [[
                'label' => TranslatedText::of('admin/dashboard.registrations_chart.dataset'),
                'data' => $this->bucketCounts($registrationsByDate, $range['granularity'], $buckets),
            ]],
            'labels' => array_column($buckets, 'label'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function getFilters(): ?array
    {
        return $this->chartFilters();
    }

    protected function getType(): string
    {
        return 'line';
    }
}
