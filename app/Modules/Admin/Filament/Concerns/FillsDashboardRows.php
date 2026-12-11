<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Modules\Admin\Filament\Widgets\AccountStatusChart;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget;
use App\Modules\Admin\Filament\Widgets\RecentActivityTable;
use App\Modules\Admin\Filament\Widgets\RegistrationsChart;
use App\Modules\Admin\Filament\Widgets\RunningAnnouncementsTable;
use App\Modules\Admin\Filament\Widgets\SystemHealthWidget;
use LogicException;

/**
 * Places a dashboard widget in one of the two columns under the full-width rows: the main column (two of the three
 * columns on wide screens) or the side column (the third). Each column stacks its widgets on its own, so a short
 * widget leaves no gap next to a tall one. The widget fills its column; `Dashboard` lays the columns out and gives a
 * column the whole width when the other one has no widget the administrator can see.
 *
 * Every widget that uses the trait must have a place in `DASHBOARD_ROWS`.
 */
trait FillsDashboardRows
{
    /**
     * The position and the column of each widget, in dashboard order. The widgets of the full-width rows (the key
     * indicators, sort 1, and the content activity chart, sort 2) are not here.
     *
     * @var array<class-string, array{sort: int, column: 'main'|'side'}>
     */
    private const array DASHBOARD_ROWS = [
        RegistrationsChart::class => ['sort' => 3, 'column' => 'main'],
        AccountStatusChart::class => ['sort' => 4, 'column' => 'side'],
        RecentActivityTable::class => ['sort' => 5, 'column' => 'main'],
        NeedsAttentionWidget::class => ['sort' => 6, 'column' => 'side'],
        SystemHealthWidget::class => ['sort' => 7, 'column' => 'side'],
        RunningAnnouncementsTable::class => ['sort' => 8, 'column' => 'main'],
        FriendshipsOverviewWidget::class => ['sort' => 9, 'column' => 'side'],
    ];

    public static function getSort(): int
    {
        return self::dashboardRow(static::class)['sort'];
    }

    /**
     * The dashboard column of the widget.
     *
     * @return 'main'|'side'
     */
    public static function getDashboardColumn(): string
    {
        return self::dashboardRow(static::class)['column'];
    }

    /**
     * The widget fills the column it is placed in.
     */
    public function getColumnSpan(): string
    {
        self::dashboardRow(static::class);

        return 'full';
    }

    /**
     * @param  string  $widget  The widget's class name.
     * @return array{sort: int, column: 'main'|'side'}
     */
    private static function dashboardRow(string $widget): array
    {
        return self::DASHBOARD_ROWS[$widget]
            ?? throw new LogicException($widget.' uses FillsDashboardRows but has no place in DASHBOARD_ROWS.');
    }
}
