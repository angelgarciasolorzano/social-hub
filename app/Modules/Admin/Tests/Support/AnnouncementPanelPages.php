<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

use App\Modules\Admin\Filament\Resources\Announcements\Pages\EditAnnouncement;
use App\Modules\Admin\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Modules\Admin\Filament\Resources\Announcements\Pages\ViewAnnouncement;
use App\Modules\Announcement\Models\Announcement;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

final class AnnouncementPanelPages
{
    /**
     * The announcements list with its table loaded, on the given tab.
     *
     * @return Testable<ListAnnouncements>
     */
    public static function list(string $activeTab): Testable
    {
        return Livewire::test(ListAnnouncements::class)
            ->set('activeTab', $activeTab)
            ->call('loadTable');
    }

    /**
     * The announcements list on the given tab with the given row action mounted.
     *
     * @return Testable<ListAnnouncements>
     */
    public static function mountRowAction(string $actionName, Announcement $announcement, string $activeTab = 'all'): Testable
    {
        return self::list($activeTab)
            ->call('mountAction', $actionName, [], [
                'table' => true,
                'recordKey' => FilamentTableRecords::recordKey($announcement),
            ]);
    }

    /**
     * The detail page of the given announcement.
     *
     * @return Testable<ViewAnnouncement>
     */
    public static function detail(Announcement $announcement): Testable
    {
        return Livewire::test(ViewAnnouncement::class, ['record' => $announcement->getKey()]);
    }

    /**
     * The detail page of the given announcement with the given header action mounted.
     *
     * @return Testable<ViewAnnouncement>
     */
    public static function mountDetailAction(string $actionName, Announcement $announcement): Testable
    {
        return self::detail($announcement)->call('mountAction', $actionName);
    }

    /**
     * The edit page of the given announcement.
     *
     * @return Testable<EditAnnouncement>
     */
    public static function edit(Announcement $announcement): Testable
    {
        return Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()]);
    }

    /**
     * Whether the page has an action mounted, so a hidden or denied action can be told apart from an open one.
     *
     * @param  Testable<ListAnnouncements>|Testable<ViewAnnouncement>|Testable<EditAnnouncement>  $testable
     */
    public static function hasMountedAction(Testable $testable): bool
    {
        return $testable->instance()->mountedActions !== [];
    }
}
