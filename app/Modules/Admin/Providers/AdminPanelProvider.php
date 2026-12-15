<?php

declare(strict_types=1);

namespace App\Modules\Admin\Providers;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use ShuvroRoy\FilamentSpatieLaravelHealth\FilamentSpatieLaravelHealthPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->authGuard('admin')
            ->login()
            ->profile()
            ->databaseNotifications()
            ->unsavedChangesAlerts()
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->recoverable()
                    ->codeWindow(1)
                    ->brandName(config()->string('app.name').' Admin'),
            ], isRequired: true)
            ->colors([
                'primary' => Color::Amber,
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->discoverResources(in: app_path('Modules/Admin/Filament/Resources'), for: 'App\Modules\Admin\Filament\Resources')
            ->discoverPages(in: app_path('Modules/Admin/Filament/Pages'), for: 'App\Modules\Admin\Filament\Pages')
            ->discoverWidgets(in: app_path('Modules/Admin/Filament/Widgets'), for: 'App\Modules\Admin\Filament\Widgets')
            ->plugin(
                FilamentSpatieLaravelHealthPlugin::make()
                    ->usingPage(HealthCheckResults::class)
                    ->authorize(fn (): bool => $this->administratorCan(AdminPermission::AdminMonitoringView))
                    ->authorizeRunChecks(fn (): bool => $this->administratorCan(AdminPermission::AdminMonitoringRunChecks))
                    ->navigationGroup(fn (): string => TranslatedText::of('admin/monitoring.navigation_group'))
                    ->navigationLabel(fn (): string => TranslatedText::of('admin/monitoring.health.navigation_label')),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                EnsureAccountIsActive::class.':admin,filament.admin.auth.login',
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * Whether the administrator signed in to the panel holds the given permission.
     */
    private function administratorCan(AdminPermission $adminPermission): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can($adminPermission->value);
    }
}
