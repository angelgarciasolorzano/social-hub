<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\SystemInfo;

use App\Modules\Admin\Data\SystemInformationData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Services\SystemInformation;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Override;

/**
 * The system page (`/admin/system-info`): the versions, environment, drivers, cached files and services the
 * application runs with, one card per group. It only reads: `SystemInformation` gathers everything.
 */
class SystemInfo extends Page
{
    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    #[Override]
    protected static ?string $slug = 'system-info';

    #[Override]
    protected string $view = 'admin::filament.system-info.system-info';

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/monitoring.system_info.title');
    }

    #[Override]
    public function getSubheading(): string
    {
        return TranslatedText::of('admin/monitoring.system_info.description');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/monitoring.system_info.navigation_label');
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The groups the view draws, one card each.
     *
     * @return list<SystemInformationData>
     */
    public function groups(): array
    {
        return resolve(SystemInformation::class)->groups();
    }

    /**
     * @return list<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RequestReportAction::make(MonitoringReportType::System),
        ];
    }
}
