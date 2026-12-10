<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Override;

/**
 * The panel's dashboard. Its grid has three columns on wide screens: the full-width rows come first, and under them
 * a main column (two of the three columns) and a side column (the third), each stacking its widgets on its own so a
 * short widget leaves no gap next to a tall one. A column with no widget the administrator can see is left out, and
 * the other one takes the whole width. On medium screens both columns take the whole width, the main one first.
 */
class Dashboard extends BaseDashboard
{
    /**
     * @return array<string, int>
     */
    #[Override]
    public function getColumns(): array
    {
        return [
            'md' => 2,
            'xl' => 3,
        ];
    }

    #[Override]
    public function getWidgetsContentComponent(): Component
    {
        return Grid::make($this->getColumns())
            ->schema(function (): array {
                $widgetsByColumn = $this->getVisibleWidgetsByColumn();
                $hasMainWidgets = $widgetsByColumn['main'] !== [];
                $hasSideWidgets = $widgetsByColumn['side'] !== [];

                return [
                    ...$this->getWidgetsSchemaComponents($widgetsByColumn['rows']),
                    ...($hasMainWidgets ? [$this->columnComponent($widgetsByColumn['main'], $hasSideWidgets ? 2 : 'full')] : []),
                    ...($hasSideWidgets ? [$this->columnComponent($widgetsByColumn['side'], $hasMainWidgets ? 1 : 'full')] : []),
                ];
            });
    }

    /**
     * The widgets the signed-in administrator can see, in dashboard order: those of the full-width rows, and those of
     * the main and the side column (the widgets placed by `FillsDashboardRows`).
     *
     * @return array{
     *     rows: list<class-string<Widget>>,
     *     main: list<class-string<Widget>>,
     *     side: list<class-string<Widget>>,
     * }
     */
    public function getVisibleWidgetsByColumn(): array
    {
        $rows = [];
        $main = [];
        $side = [];

        foreach ($this->getWidgets() as $widget) {
            $widgetClass = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

            if (! $widgetClass::canView()) {
                continue;
            }

            match (method_exists($widgetClass, 'getDashboardColumn') ? $widgetClass::getDashboardColumn() : null) {
                'main' => $main[] = $widgetClass,
                'side' => $side[] = $widgetClass,
                default => $rows[] = $widgetClass,
            };
        }

        return ['rows' => $rows, 'main' => $main, 'side' => $side];
    }

    /**
     * One dashboard column: its widgets stacked, taking the given columns of the grid on wide screens.
     *
     * @param  list<class-string<Widget>>  $widgets
     */
    private function columnComponent(array $widgets, int|string $wideScreenColumns): Grid
    {
        return Grid::make(1)
            ->schema($this->getWidgetsSchemaComponents($widgets))
            ->columnSpan([
                'default' => 'full',
                'xl' => $wideScreenColumns,
            ]);
    }
}
