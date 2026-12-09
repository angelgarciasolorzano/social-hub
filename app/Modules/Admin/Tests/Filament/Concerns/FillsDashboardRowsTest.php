<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Widgets\RegistrationsChart;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\User\Models\User;
use Filament\Widgets\Widget;
use Tests\TestCase;

/**
 * The concern's methods, through a widget that uses it without a row of its own. The widget is an anonymous class:
 * a named class in a test file would break Composer's PSR-4 autoload map. The widgets of the rows are named by their
 * class name as text, like the concern's rows do: some do not exist yet.
 *
 * @return array{
 *     sort: Closure(): int,
 *     columnSpan: Closure(): (string|array<string, int>),
 *     columnSpanOf: Closure(string): (string|array<string, int>),
 * }
 */
function widgetWithoutDashboardRow(): array
{
    $widget = new class extends Widget
    {
        use FillsDashboardRows;

        /**
         * The columns of a widget of the dashboard rows, read through the concern.
         *
         * @param  string  $widget  The widget's class name.
         * @return string|array<string, int>
         */
        public function columnSpanOf(string $widget): string|array
        {
            return self::dashboardColumnSpan($widget);
        }
    };

    return [
        'sort' => $widget::getSort(...),
        'columnSpan' => $widget->getColumnSpan(...),
        'columnSpanOf' => $widget->columnSpanOf(...),
    ];
}

/**
 * The columns of the given widget of the dashboard rows.
 *
 * @param  string  $widget  The widget's class name.
 * @return string|array<string, int>
 */
function dashboardColumnSpanOf(string $widget): string|array
{
    return widgetWithoutDashboardRow()['columnSpanOf']($widget);
}

function actingAsDashboardAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    if ($adminPermissions !== []) {
        $user->givePermissionTo(array_map(
            static fn (AdminPermission $adminPermission): string => $adminPermission->value,
            $adminPermissions,
        ));
    }

    $testCase->actingAs($user, 'admin');

    return $user;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('gives the narrow widget the third column next to a wide widget the administrator can see', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsDashboardAdministrator($testCase, AdminPermission::AdminDashboardView);

    expect(dashboardColumnSpanOf('App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart'))->toBe(['md' => 2, 'xl' => 1]);
});

it('gives the wide widget two columns next to a narrow widget the administrator can see', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsDashboardAdministrator($testCase, AdminPermission::AdminUsersFriendships);

    expect(dashboardColumnSpanOf('App\\Modules\\Admin\\Filament\\Widgets\\RunningAnnouncementsTable'))->toBe(['md' => 2, 'xl' => 2]);
});

it('gives the whole row to a widget whose partner the administrator cannot see', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsDashboardAdministrator($testCase);

    expect(dashboardColumnSpanOf('App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart'))->toBe('full')
        ->and(dashboardColumnSpanOf('App\\Modules\\Admin\\Filament\\Widgets\\RunningAnnouncementsTable'))->toBe('full');
});

it('gives the whole row to a widget whose partner does not exist', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsDashboardAdministrator($testCase, AdminPermission::AdminDashboardView, AdminPermission::AdminUsersFriendships);

    expect(class_exists('App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart'))->toBeFalse()
        ->and(dashboardColumnSpanOf(RegistrationsChart::class))->toBe('full')
        ->and(dashboardColumnSpanOf(FriendshipsOverviewWidget::class))->toBe('full');
})->skip(
    fn (): bool => class_exists('App\\Modules\\Admin\\Filament\\Widgets\\AccountStatusChart'),
    'AccountStatusChart exists: the dashboard composition test covers the rows now.',
);

it('rejects a widget that uses the concern without a row', function (): void {
    $widgetWithoutRow = widgetWithoutDashboardRow();

    expect($widgetWithoutRow['sort'])
        ->toThrow(LogicException::class, 'uses FillsDashboardRows but has no row in DASHBOARD_ROWS.')
        ->and($widgetWithoutRow['columnSpan'])
        ->toThrow(LogicException::class, 'uses FillsDashboardRows but has no row in DASHBOARD_ROWS.');
});
