<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Database\Factories\ActivityLogFactory;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogAuthEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogContentEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogLikeEvent;
use App\Modules\ActivityLog\Enums\Events\ActivityLogTrustedDeviceEvent;
use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Database\Factories\RoleFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Modules\Admin\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Modules\Admin\Filament\Resources\ActivityLogs\Widgets\ActivityLogOverview;
use App\Modules\Admin\Filament\Resources\ActivityLogs\Widgets\ActivityLogSummaryWidget;
use App\Modules\Admin\Filament\Resources\Roles\RoleResource;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** @return array<mixed, mixed> */
function activityLogSummaryChartData(ActivityLogSummaryWidget $activityLogSummaryWidget): array
{
    $cachedDataMethod = new ReflectionMethod(ChartWidget::class, 'getCachedData');
    $chartData = $cachedDataMethod->invoke($activityLogSummaryWidget);

    throw_unless(is_array($chartData), LogicException::class, 'The activity summary chart must return chart data.');

    return $chartData;
}

/**
 * @return array{datasetLabel: string, labels: list<string>, counts: list<int>}
 */
function activityLogSummaryChartPayload(ActivityLogSummaryWidget $activityLogSummaryWidget): array
{
    $chartData = activityLogSummaryChartData($activityLogSummaryWidget);
    $labels = $chartData['labels'] ?? null;
    $datasets = $chartData['datasets'] ?? null;
    $firstDataset = is_array($datasets) ? ($datasets[0] ?? null) : null;
    $datasetLabel = is_array($firstDataset) ? ($firstDataset['label'] ?? null) : null;
    $counts = is_array($firstDataset) ? ($firstDataset['data'] ?? null) : null;

    throw_unless(
        is_array($labels)
            && array_is_list($labels)
            && is_string($datasetLabel)
            && is_array($counts)
            && array_is_list($counts),
        LogicException::class,
        'The activity summary chart must return its chart data.',
    );

    /** @var list<mixed> $labels */
    /** @var list<mixed> $counts */
    $eventLabels = [];

    foreach ($labels as $label) {
        throw_unless(is_string($label), LogicException::class, 'The activity chart labels must be strings.');
        $eventLabels[] = $label;
    }

    $eventCounts = [];

    foreach ($counts as $count) {
        throw_unless(is_int($count), LogicException::class, 'The activity chart counts must be integers.');
        $eventCounts[] = $count;
    }

    return [
        'datasetLabel' => $datasetLabel,
        'labels' => $eventLabels,
        'counts' => $eventCounts,
    ];
}

/**
 * The keys of the activities shown on the current page of the list.
 *
 * @param  Testable<ListActivityLogs>  $testable
 * @return list<string>
 */
function visibleActivityLogKeys(Testable $testable): array
{
    return FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable->call('loadTable')), ActivityLog::class);
}

/**
 * Sign in as an administrator who can read the activity log.
 */
function actingAsActivityLogReader(TestCase $testCase): User
{
    return AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminActivityReader);
}

/** @return Testable<ListActivityLogs> */
function activityLogsPageForTesting(): Testable
{
    return Livewire::test(ListActivityLogs::class)->call('loadTable');
}

/**
 * Count the queries that rendering the first page of the list runs, leaving out the
 * role and permission lookups, which depend on Spatie's cache and not on the rows.
 */
function countActivityLogListQueries(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    activityLogsPageForTesting()->assertOk();

    $listQueries = array_filter(
        array_column(DB::getQueryLog(), 'query'),
        fn (string $query): bool => preg_match('/\b(permissions|roles)\b/', $query) !== 1,
    );

    DB::disableQueryLog();

    return count($listQueries);
}

/**
 * Create one activity on each kind of subject, performed by a new user.
 */
function createActivityLogsOnEverySubjectType(): void
{
    $user = createUser();
    $post = createPost($user);
    $comment = createCommentOn($post, $user);

    ActivityLogFactory::new()->forEvent(ActivityLogContentEvent::PostCreated)->causedBy($user)->performedOn($post)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogContentEvent::CommentCreated)->causedBy($user)->performedOn($comment)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->causedBy($user)->performedOn(createUser())->createOne();
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('defers loading the activity log table and displays a loading skeleton', function (): void {
    actingAsActivityLogReader($this);

    $testable = Livewire::test(ListActivityLogs::class)->assertOk();
    $table = FilamentTableRecords::table($testable)->getTable();

    expect($table->isLazyLoaded())->toBeTrue()
        ->and($table->hasLoadingSkeleton())->toBeTrue();
});

it('denies the list to an administrator without admin.activity.viewAny', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    Livewire::test(ListActivityLogs::class)->assertForbidden();

    expect(ActivityLogResource::canAccess())->toBeFalse();
});

it('shows the list and its navigation item to an activity reader', function (): void {
    actingAsActivityLogReader($this);

    Livewire::test(ListActivityLogs::class)->assertOk();

    expect(ActivityLogResource::canAccess())->toBeTrue();
});

it('registers the aggregate summary on the activity log page', function (): void {
    actingAsActivityLogReader($this);

    $component = Livewire::test(ListActivityLogs::class)->assertOk()->instance();
    throw_unless($component instanceof ListActivityLogs, LogicException::class, 'The activity log page was not mounted.');
    $headerWidgetsMethod = new ReflectionMethod(ListActivityLogs::class, 'getHeaderWidgets');
    $headerWidgets = $headerWidgetsMethod->invoke($component);
    throw_unless(is_array($headerWidgets), LogicException::class, 'The activity log page must return its header widgets.');

    expect($headerWidgets)
        ->toContain(ActivityLogOverview::class)
        ->toContain(ActivityLogSummaryWidget::class);
});

it('summarizes event types and accessible content in the active language within the fixed seven-day window', function (
    PreferredLocale $preferredLocale,
    string $expectedHeading,
    string $expectedDescription,
    string $expectedDatasetLabel,
    string $expectedAssistiveContent,
    array $expectedChart,
): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    app()->setLocale($preferredLocale->value);

    $user = actingAsActivityLogReader($this);
    $user->update(['preferred_locale' => $preferredLocale->value]);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->createOne([
        'created_at' => '2026-06-09 00:00:00',
    ]);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->createOne([
        'created_at' => '2026-06-15 12:00:00',
    ]);

    ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::UserLoggedIn)->createOne([
        'created_at' => '2026-06-15 23:59:59',
    ]);

    ActivityLogFactory::new()->forEvent(ActivityLogLikeEvent::Added)->createOne([
        'created_at' => '2026-06-15 12:00:00',
    ]);

    ActivityLogFactory::new()->forEvent(ActivityLogTrustedDeviceEvent::Renamed)->createOne([
        'created_at' => '2026-06-15 12:00:00',
    ]);

    ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::LoginFailed)->createOne([
        'created_at' => '2026-06-08 23:59:59',
    ]);

    $testable = Livewire::test(ActivityLogSummaryWidget::class)
        ->assertOk()
        ->assertSeeText($expectedHeading)
        ->assertSeeText($expectedDescription)
        ->assertSeeText($expectedAssistiveContent);

    $component = $testable->instance();

    throw_unless($component instanceof ActivityLogSummaryWidget, LogicException::class, 'The activity summary widget was not mounted.');

    $chartData = activityLogSummaryChartPayload($component);

    expect($chartData['datasetLabel'])
        ->toBe($expectedDatasetLabel)
        ->and(array_combine($chartData['labels'], $chartData['counts']))
        ->toBe($expectedChart);
})->with([
    'English' => [
        PreferredLocale::ENGLISH,
        'Activity events (last 7 days)',
        '5 events in the last 7 days.',
        'Events',
        'Event distribution: Role Granted: 2, User Logged In: 1, Like Added: 1, Trusted Device Renamed: 1.',
        [
            'Role Granted' => 2,
            'User Logged In' => 1,
            'Like Added' => 1,
            'Trusted Device Renamed' => 1,
        ],
    ],
    'Spanish' => [
        PreferredLocale::SPANISH,
        'Eventos de actividad (últimos 7 días)',
        '5 eventos en los últimos 7 días.',
        'Eventos',
        'Distribución de eventos: Rol asignado: 2, Inicio de sesión: 1, Me gusta agregado: 1, Dispositivo de confianza renombrado: 1.',
        [
            'Rol asignado' => 2,
            'Inicio de sesión' => 1,
            'Me gusta agregado' => 1,
            'Dispositivo de confianza renombrado' => 1,
        ],
    ],
]);

it('shows the localized empty state and an empty chart when there are no recent activity events', function (
    PreferredLocale $preferredLocale,
    string $expectedDescription,
    string $expectedEmptyHeading,
    string $expectedEmptyDescription,
): void {
    app()->setLocale($preferredLocale->value);

    $user = actingAsActivityLogReader($this);
    $user->update(['preferred_locale' => $preferredLocale->value]);

    $testable = Livewire::test(ActivityLogSummaryWidget::class)
        ->assertOk()
        ->assertSeeText($expectedDescription)
        ->assertSeeText($expectedEmptyHeading)
        ->assertSeeText($expectedEmptyDescription);

    $component = $testable->instance();
    throw_unless($component instanceof ActivityLogSummaryWidget, LogicException::class, 'The activity summary widget was not mounted.');

    expect($component->isEmpty())->toBeTrue()
        ->and(activityLogSummaryChartData($component))
        ->toBeEmpty();
})->with([
    'English' => [
        PreferredLocale::ENGLISH,
        '0 events in the last 7 days.',
        'No activity in the last 7 days',
        'There are no activity events to summarize for this period.',
    ],
    'Spanish' => [
        PreferredLocale::SPANISH,
        '0 eventos en los últimos 7 días.',
        'Sin actividad en los últimos 7 días',
        'No hay eventos de actividad para resumir en este período.',
    ],
]);

it('uses a singular activity description in the active language', function (PreferredLocale $preferredLocale, string $expectedDescription): void {
    app()->setLocale($preferredLocale->value);

    $user = actingAsActivityLogReader($this);
    $user->update(['preferred_locale' => $preferredLocale->value]);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->createOne();

    Livewire::test(ActivityLogSummaryWidget::class)
        ->assertOk()
        ->assertSeeText($expectedDescription);
})->with([
    'English' => [PreferredLocale::ENGLISH, '1 event in the last 7 days.'],
    'Spanish' => [PreferredLocale::SPANISH, '1 evento en los últimos 7 días.'],
]);

it('translates unknown event labels for the chart without changing null events or their counts', function (
    PreferredLocale $preferredLocale,
    string $expectedAssistiveContent,
    string $expectedDatasetLabel,
    array $expectedChart,
): void {
    app()->setLocale($preferredLocale->value);

    $user = actingAsActivityLogReader($this);
    $user->update(['preferred_locale' => $preferredLocale->value]);

    $activityLog = ActivityLogFactory::new()->createOne(['event' => null]);
    $secondUnknownEvent = ActivityLogFactory::new()->createOne(['event' => null]);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->createOne();

    $testable = Livewire::test(ActivityLogSummaryWidget::class)
        ->assertOk()
        ->assertSeeText($expectedAssistiveContent);

    $component = $testable->instance();

    throw_unless($component instanceof ActivityLogSummaryWidget, LogicException::class, 'The activity summary widget was not mounted.');

    $chartData = activityLogSummaryChartPayload($component);

    expect($chartData['datasetLabel'])
        ->toBe($expectedDatasetLabel)
        ->and(array_combine($chartData['labels'], $chartData['counts']))
        ->toBe($expectedChart)
        ->and($activityLog->refresh()->event)
        ->toBeNull()
        ->and($secondUnknownEvent->refresh()->event)
        ->toBeNull();
})->with([
    'English' => [
        PreferredLocale::ENGLISH,
        'Event distribution: Unspecified event: 2, Role Granted: 1.',
        'Events',
        [
            'Unspecified event' => 2,
            'Role Granted' => 1,
        ],
    ],
    'Spanish' => [
        PreferredLocale::SPANISH,
        'Distribución de eventos: Evento no especificado: 2, Rol asignado: 1.',
        'Eventos',
        [
            'Evento no especificado' => 2,
            'Rol asignado' => 1,
        ],
    ],
]);

it('denies the summary widget to an administrator without activity access', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    Livewire::test(ActivityLogSummaryWidget::class)->assertForbidden();
});

it('does not render activity properties in the summary page', function (): void {
    actingAsActivityLogReader($this);
    $privateContent = 'private-comment-content-91b63e';

    ActivityLogFactory::new()->forEvent(ActivityLogContentEvent::CommentCreated)->createOne([
        'properties' => ['content' => $privateContent],
    ]);

    activityLogsPageForTesting()
        ->assertOk()
        ->assertDontSee($privateContent);
});

it('lists each activity with readable log, event, performer and subject', function (): void {
    $user = actingAsActivityLogReader($this);
    $target = createUser();

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->causedBy($user)->performedOn($target)->createOne();

    activityLogsPageForTesting()
        ->assertSeeText('Admin')
        ->assertSeeText('Role Granted')
        ->assertSeeText($user->name)
        ->assertSeeText('User #'.$target->id);
});

it('names a role subject by its shown name and links it to the role', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminActivityReader, AdminRole::AdminRolesReader);
    $systemRole = Role::query()->where('name', AdminRole::AdminPostsReader->value)->where('guard_name', Role::GUARD_NAME)->sole();
    $customRole = RoleFactory::new()->createOne(['label' => 'Soporte de cuentas']);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RolePermissionGranted)->performedOn($systemRole)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleCreated)->performedOn($customRole)->createOne();

    activityLogsPageForTesting()
        ->assertSeeText(AdminRole::AdminPostsReader->label())
        ->assertSeeText('Soporte de cuentas')
        ->assertDontSeeText('Role #'.$systemRole->id)
        ->assertSee(RoleResource::getUrl('view', ['record' => $customRole]), false);
});

it('keeps the type and id of a deleted role, without a link', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminActivityReader, AdminRole::AdminRolesReader);
    $deletedRole = RoleFactory::new()->createOne(['label' => 'Soporte de cuentas']);

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleDeleted)->performedOn($deletedRole)->createOne();

    $deletedRoleId = $deletedRole->id;
    $deletedRoleUrl = RoleResource::getUrl('view', ['record' => $deletedRole]);
    $deletedRole->delete();

    activityLogsPageForTesting()
        ->assertSeeText('Role #'.$deletedRoleId.' (deleted)')
        ->assertDontSeeText('Soporte de cuentas')
        ->assertDontSee($deletedRoleUrl, false);
});

it('lists anonymous activities and deleted performers or subjects without failing', function (): void {
    actingAsActivityLogReader($this);
    $deletedUser = createUser();
    $deletedComment = createComment();

    ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::LoginFailed)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogContentEvent::CommentDeleted)->causedBy($deletedUser)->performedOn($deletedComment)->createOne();

    $deletedUserId = $deletedUser->id;
    $deletedCommentId = $deletedComment->id;
    $deletedComment->forceDelete();
    $deletedUser->delete();

    activityLogsPageForTesting()
        ->assertOk()
        ->assertSeeText('Anonymous')
        ->assertSeeText('None')
        ->assertSeeText('Deleted user #'.$deletedUserId)
        ->assertSeeText('Comment #'.$deletedCommentId.' (deleted)');
});

it('shows the activity columns, filters and parties in Spanish', function (): void {
    app()->setLocale('es');

    $user = actingAsActivityLogReader($this);
    $target = createUser();
    $deletedUser = createUser();
    $deletedComment = createComment();

    ActivityLogFactory::new()->forEvent(ActivityLogAdminEvent::RoleGranted)->causedBy($user)->performedOn($target)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::LoginFailed)->createOne();
    ActivityLogFactory::new()->forEvent(ActivityLogContentEvent::CommentDeleted)->causedBy($deletedUser)->performedOn($deletedComment)->createOne();

    $deletedUserId = $deletedUser->id;
    $deletedCommentId = $deletedComment->id;
    $deletedComment->forceDelete();
    $deletedUser->delete();

    activityLogsPageForTesting()
        ->assertOk()
        ->assertSee('Fecha')
        ->assertSee('Registro')
        ->assertSee('Evento')
        ->assertSee('Realizado por')
        ->assertSee('Sobre')
        ->assertSee('Desde')
        ->assertSee('Hasta')
        ->assertSeeText('Usuario #'.$target->id)
        ->assertSeeText('Anónimo')
        ->assertSeeText('Ninguno')
        ->assertSeeText('Usuario #'.$deletedUserId.' (ya no existe)')
        ->assertSeeText('Comentario #'.$deletedCommentId.' (ya no existe)')
        ->assertDontSeeText('Performed by');
});

it('orders the newest activity first', function (): void {
    actingAsActivityLogReader($this);

    $olderActivityLog = ActivityLogFactory::new()->createOne();
    $newerActivityLog = ActivityLogFactory::new()->createOne();

    expect(visibleActivityLogKeys(Livewire::test(ListActivityLogs::class)))
        ->toBe([FilamentTableRecords::recordKey($newerActivityLog), FilamentTableRecords::recordKey($olderActivityLog)]);
});

it('filters by log and by event', function (): void {
    actingAsActivityLogReader($this);

    $likeActivityLog = ActivityLogFactory::new()->forEvent(ActivityLogLikeEvent::Added)->createOne();
    $loginActivityLog = ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::UserLoggedIn)->createOne();
    $logoutActivityLog = ActivityLogFactory::new()->forEvent(ActivityLogAuthEvent::UserLoggedOut)->createOne();

    $testable = Livewire::test(ListActivityLogs::class)->set('tableFilters.log_name', ['value' => 'auth']);
    $byEvent = Livewire::test(ListActivityLogs::class)->set('tableFilters.event', ['value' => 'auth.logout']);

    expect(visibleActivityLogKeys($testable))
        ->toEqualCanonicalizing([FilamentTableRecords::recordKey($loginActivityLog), FilamentTableRecords::recordKey($logoutActivityLog)])
        ->and(visibleActivityLogKeys($byEvent))->toBe([FilamentTableRecords::recordKey($logoutActivityLog)])
        ->and(visibleActivityLogKeys($testable))->not->toContain(FilamentTableRecords::recordKey($likeActivityLog));
});

it('filters by the user who performed the activity', function (): void {
    actingAsActivityLogReader($this);
    $user = createUser();
    $otherUser = createUser();

    $userActivityLog = ActivityLogFactory::new()->causedBy($user)->createOne();
    ActivityLogFactory::new()->causedBy($otherUser)->createOne();
    ActivityLogFactory::new()->performedOn($user)->createOne();

    $testable = Livewire::test(ListActivityLogs::class)->set('tableFilters.causer.causer_id', $user->id);

    expect(visibleActivityLogKeys($testable))->toBe([FilamentTableRecords::recordKey($userActivityLog)]);
});

it('filters by date range', function (): void {
    actingAsActivityLogReader($this);

    $oldActivityLog = ActivityLogFactory::new()->createOne(['created_at' => '2026-01-10 10:00:00']);
    $recentActivityLog = ActivityLogFactory::new()->createOne(['created_at' => '2026-10-10 10:00:00']);

    $testable = Livewire::test(ListActivityLogs::class)
        ->set('tableFilters.created_at.created_from', '2026-10-01')
        ->set('tableFilters.created_at.created_until', '2026-10-31');

    expect(visibleActivityLogKeys($testable))
        ->toBe([FilamentTableRecords::recordKey($recentActivityLog)])
        ->not->toContain(FilamentTableRecords::recordKey($oldActivityLog));
});

it('runs the same number of queries for a few or many activities, links included', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles(
        $this,
        AdminRole::Admin,
        AdminRole::AdminActivityReader,
        AdminRole::AdminUsersReader,
        AdminRole::AdminPostsReader,
    );

    createActivityLogsOnEverySubjectType();
    $queriesForFewActivities = countActivityLogListQueries();

    foreach (range(1, 3) as $iteration) {
        createActivityLogsOnEverySubjectType();
    }

    expect(countActivityLogListQueries())->toBe($queriesForFewActivities);
});
