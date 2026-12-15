<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Concerns\ReadsAggregateCounts;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Override;

/**
 * How many accounts are active and verified, active without a verified email address, or suspended, in one
 * aggregate query. It shares the third row of the dashboard with the registrations chart.
 */
class AccountStatusChart extends ChartWidget
{
    use FillsDashboardRows;
    use HasDashboardHeadingIcon;
    use ReadsAggregateCounts;

    /**
     * The color of each slice, in the order of the slices.
     */
    private const array SLICE_COLORS = ['#10b981', '#f59e0b', '#ef4444'];

    #[Override]
    protected ?string $maxHeight = '260px';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/dashboard.account_status_chart.heading'),
            Heroicon::OutlinedChartPie,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/dashboard.account_status_chart.description');
    }

    #[Override]
    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/dashboard.account_status_chart.empty_heading');
    }

    #[Override]
    public function getEmptyStateDescription(): string
    {
        return TranslatedText::of('admin/dashboard.account_status_chart.empty_description');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('viewAny', User::class);
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<int>, backgroundColor: list<string>}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $accountCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND email_verified_at IS NOT NULL THEN 1 ELSE 0 END) as active_verified',
                [AccountStatus::Active->value],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND email_verified_at IS NULL THEN 1 ELSE 0 END) as active_unverified',
                [AccountStatus::Active->value],
            )
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as suspended', [AccountStatus::Suspended->value]), ['active_verified', 'active_unverified', 'suspended']);

        if (array_sum($accountCounts) === 0) {
            return [];
        }

        return [
            'datasets' => [[
                'label' => TranslatedText::of('admin/dashboard.account_status_chart.dataset'),
                'data' => array_values($accountCounts),
                'backgroundColor' => self::SLICE_COLORS,
            ]],
            'labels' => [
                TranslatedText::of('admin/dashboard.account_status_chart.slices.active_verified'),
                TranslatedText::of('admin/dashboard.account_status_chart.slices.active_unverified'),
                TranslatedText::of('admin/dashboard.account_status_chart.slices.suspended'),
            ],
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'doughnut';
    }
}
