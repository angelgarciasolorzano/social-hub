<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Modules\Admin\Filament\Widgets\RegistrationsChart;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use Filament\Widgets\Widget;
use LogicException;

/**
 * Places a dashboard widget that shares its row with another one: a wide widget takes two of the three columns
 * and a narrow one takes the third. When the administrator cannot see the other widget of the row, the widget takes
 * the whole row, so the dashboard has no gaps. On medium screens, where the grid has two columns, each widget takes
 * the whole row.
 *
 * Every widget that uses the trait must have a row in `DASHBOARD_ROWS`. The rows name the widgets by their class
 * name as text, so a row may name a widget that does not exist yet: it counts as one that cannot be seen.
 */
trait FillsDashboardRows
{
    /**
     * The position, the columns and the other widget of the row of each widget, in dashboard order. The widgets
     * that do not share a row (the key indicators, sort 1, and the content activity chart, sort 2) are not here.
     *
     * @var array<string, array{sort: int, columns: int, partner: string}>
     */
    private const array DASHBOARD_ROWS = [
        RegistrationsChart::class => ['sort' => 3, 'columns' => 2, 'partner' => 'App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart'],
        'App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart' => ['sort' => 4, 'columns' => 1, 'partner' => RegistrationsChart::class],
        'App\\Modules\\Admin\\Filament\\Widgets\\RecentActivityTable' => ['sort' => 5, 'columns' => 2, 'partner' => 'App\\Modules\\Admin\\Filament\\Widgets\\NeedsAttentionWidget'],
        'App\\Modules\\Admin\\Filament\\Widgets\\NeedsAttentionWidget' => ['sort' => 6, 'columns' => 1, 'partner' => 'App\\Modules\\Admin\\Filament\\Widgets\\RecentActivityTable'],
        'App\\Modules\\Admin\\Filament\\Widgets\\RunningAnnouncementsTable' => ['sort' => 7, 'columns' => 2, 'partner' => FriendshipsOverviewWidget::class],
        FriendshipsOverviewWidget::class => ['sort' => 8, 'columns' => 1, 'partner' => 'App\\Modules\\Admin\\Filament\\Widgets\\RunningAnnouncementsTable'],
    ];

    public static function getSort(): int
    {
        return self::dashboardRow(static::class)['sort'];
    }

    /**
     * @return string|array<string, int>
     */
    public function getColumnSpan(): string|array
    {
        return self::dashboardColumnSpan(static::class);
    }

    /**
     * The columns of the given widget next to the other widget of its row, or the whole row when the administrator
     * cannot see that widget.
     *
     * @param  string  $widget  The widget's class name.
     * @return string|array<string, int>
     */
    protected static function dashboardColumnSpan(string $widget): string|array
    {
        $dashboardRow = self::dashboardRow($widget);
        $partner = $dashboardRow['partner'];

        if (! is_subclass_of($partner, Widget::class) || ! $partner::canView()) {
            return 'full';
        }

        return [
            'md' => 2,
            'xl' => $dashboardRow['columns'],
        ];
    }

    /**
     * @param  string  $widget  The widget's class name.
     * @return array{sort: int, columns: int, partner: string}
     */
    private static function dashboardRow(string $widget): array
    {
        return self::DASHBOARD_ROWS[$widget]
            ?? throw new LogicException($widget.' uses FillsDashboardRows but has no row in DASHBOARD_ROWS.');
    }
}
