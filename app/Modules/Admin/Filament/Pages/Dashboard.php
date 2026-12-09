<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Override;

/**
 * The panel's dashboard. Its grid has three columns on wide screens, so a row can hold a wide widget (two columns)
 * next to a narrow one (one column).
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
}
