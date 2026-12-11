<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Widgets\AccountStatusChart;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget;
use App\Modules\Admin\Filament\Widgets\RecentActivityTable;
use App\Modules\Admin\Filament\Widgets\RegistrationsChart;
use App\Modules\Admin\Filament\Widgets\RunningAnnouncementsTable;
use App\Modules\Admin\Filament\Widgets\SystemHealthWidget;
use Filament\Widgets\Widget;

/**
 * The concern's methods, through a widget that uses it without a place of its own. The widget is an anonymous class:
 * a named class in a test file would break Composer's PSR-4 autoload map.
 *
 * @return array{
 *     sort: Closure(): int,
 *     column: Closure(): string,
 *     columnSpan: Closure(): string,
 * }
 */
function widgetWithoutDashboardPlace(): array
{
    $widget = new class extends Widget
    {
        use FillsDashboardRows;
    };

    return [
        'sort' => $widget::getSort(...),
        'column' => $widget::getDashboardColumn(...),
        'columnSpan' => $widget->getColumnSpan(...),
    ];
}

it('places each widget in its column, in dashboard order', function (): void {
    expect([
        RegistrationsChart::class => [RegistrationsChart::getSort(), RegistrationsChart::getDashboardColumn()],
        AccountStatusChart::class => [AccountStatusChart::getSort(), AccountStatusChart::getDashboardColumn()],
        RecentActivityTable::class => [RecentActivityTable::getSort(), RecentActivityTable::getDashboardColumn()],
        NeedsAttentionWidget::class => [NeedsAttentionWidget::getSort(), NeedsAttentionWidget::getDashboardColumn()],
        SystemHealthWidget::class => [SystemHealthWidget::getSort(), SystemHealthWidget::getDashboardColumn()],
        RunningAnnouncementsTable::class => [RunningAnnouncementsTable::getSort(), RunningAnnouncementsTable::getDashboardColumn()],
        FriendshipsOverviewWidget::class => [FriendshipsOverviewWidget::getSort(), FriendshipsOverviewWidget::getDashboardColumn()],
    ])->toBe([
        RegistrationsChart::class => [3, 'main'],
        AccountStatusChart::class => [4, 'side'],
        RecentActivityTable::class => [5, 'main'],
        NeedsAttentionWidget::class => [6, 'side'],
        SystemHealthWidget::class => [7, 'side'],
        RunningAnnouncementsTable::class => [8, 'main'],
        FriendshipsOverviewWidget::class => [9, 'side'],
    ]);
});

it('makes each widget fill its column', function (): void {
    expect((new RegistrationsChart)->getColumnSpan())->toBe('full')
        ->and((new NeedsAttentionWidget)->getColumnSpan())->toBe('full');
});

it('rejects a widget that uses the concern without a place', function (): void {
    $widgetWithoutPlace = widgetWithoutDashboardPlace();

    expect($widgetWithoutPlace['sort'])
        ->toThrow(LogicException::class, 'uses FillsDashboardRows but has no place in DASHBOARD_ROWS.')
        ->and($widgetWithoutPlace['column'])
        ->toThrow(LogicException::class, 'uses FillsDashboardRows but has no place in DASHBOARD_ROWS.')
        ->and($widgetWithoutPlace['columnSpan'])
        ->toThrow(LogicException::class, 'uses FillsDashboardRows but has no place in DASHBOARD_ROWS.');
});
