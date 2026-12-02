<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\User\Enums\PreferredLocale;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The announcements list with its table loaded, on the given tab.
 *
 * @return Testable<ListAnnouncements>
 */
function announcementsListPage(string $activeTab = 'active'): Testable
{
    return Livewire::test(ListAnnouncements::class)
        ->set('activeTab', $activeTab)
        ->call('loadTable');
}

/**
 * The keys of the announcements the list shows on the given tab.
 *
 * @return list<string>
 */
function listedAnnouncementKeys(string $activeTab = 'active'): array
{
    return FilamentTableRecords::visibleRecordKeys(
        FilamentTableRecords::table(announcementsListPage($activeTab)),
        Announcement::class,
    );
}

/**
 * The announcement factory, typed for static analysis.
 */
function listAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

/**
 * Count the queries run while rendering the list; call it once first so permission
 * and schema caches are warm and both measurements compare rows only.
 */
function countAnnouncementsListQueries(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    announcementsListPage('all');

    $queryCount = count(DB::connection()->getQueryLog());
    DB::disableQueryLog();

    return $queryCount;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('denies the list to an administrator without admin.announcements.viewAny', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    Livewire::test(ListAnnouncements::class)->assertForbidden();

    expect(AnnouncementResource::canAccess())->toBeFalse();
});

it('hides the create button from an administrator who can only list announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin);
    grantAdminPermissionThroughTestRole($user, AdminPermission::AdminAnnouncementsViewAny);

    Livewire::test(ListAnnouncements::class)
        ->assertOk()
        ->assertDontSee('New announcement');
});

describe('with the announcements manager role', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('defers loading the table and opens on the active tab', function (): void {
        $testable = Livewire::test(ListAnnouncements::class)->assertOk();
        $table = FilamentTableRecords::table($testable)->getTable();

        expect(AnnouncementResource::canAccess())->toBeTrue()
            ->and($testable->get('activeTab'))->toBe('active')
            ->and($table->isLazyLoaded())->toBeTrue()
            ->and($table->hasLoadingSkeleton())->toBeTrue();
    });

    it('translates the schedule tabs and dialog badge tooltip in the selected locale', function (
        string $locale,
        array $expectedLabels,
        string $expectedTooltip,
    ): void {
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $tabs = announcementsListPage('active_dialogs')->instance()->getCachedTabs();

            expect(array_keys($tabs))->toBe(['scheduled', 'active', 'expired', 'active_dialogs', 'all']);

            foreach ($expectedLabels as $tabName => $expectedLabel) {
                expect($tabs[$tabName]->getLabel())->toBe($expectedLabel);
            }

            expect($tabs['active_dialogs']->getBadgeTooltip())->toBe($expectedTooltip)
                ->and($tabs['active_dialogs']->getBadge())->toBe('0');
        } finally {
            app()->setLocale($originalLocale);
        }
    })->with([
        'English' => [
            'en',
            [
                'scheduled' => 'Scheduled',
                'active' => 'Active',
                'expired' => 'Expired',
                'active_dialogs' => 'Active dialogs',
                'all' => 'All',
            ],
            'Dialogs interrupt users until they close them.',
        ],
        'Spanish' => [
            'es',
            [
                'scheduled' => 'Programados',
                'active' => 'Activos',
                'expired' => 'Finalizados',
                'active_dialogs' => 'Diálogos activos',
                'all' => 'Todos',
            ],
            'Los diálogos interrumpen a los usuarios hasta que los cierran.',
        ],
    ]);

    it('shows the create button', function (): void {
        Livewire::test(ListAnnouncements::class)->assertSee('New announcement');
    });

    it('does not show a pending-review tab to a manager without review permission', function (): void {
        listAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();

        $tabs = announcementsListPage('all')->instance()->getCachedTabs();

        expect($tabs)->not->toHaveKey('pending_review');
    });

    it('shows on each tab only the announcements of that schedule', function (): void {
        $announcement = listAnnouncementFactory()->scheduled()->createOne();
        $active = listAnnouncementFactory()->active()->createOne();
        $withoutEnd = listAnnouncementFactory()->createOne(['starts_at' => now()->subDay(), 'ends_at' => null]);
        $expired = listAnnouncementFactory()->expired()->createOne();

        expect(listedAnnouncementKeys('scheduled'))->toBe([FilamentTableRecords::recordKey($announcement)])
            ->and(listedAnnouncementKeys('active'))->toEqualCanonicalizing([
                FilamentTableRecords::recordKey($active),
                FilamentTableRecords::recordKey($withoutEnd),
            ])
            ->and(listedAnnouncementKeys('expired'))->toBe([FilamentTableRecords::recordKey($expired)])
            ->and(listedAnnouncementKeys('all'))->toHaveCount(4);
    });

    it('keeps running drafts, announcements in review and rejected ones off the active tab', function (): void {
        $announcement = listAnnouncementFactory()->active()->createOne();
        listAnnouncementFactory()->active()->withStatus(AnnouncementStatus::Draft)->createOne();
        listAnnouncementFactory()->active()->withStatus(AnnouncementStatus::InReview)->createOne();
        listAnnouncementFactory()->active()->withStatus(AnnouncementStatus::Rejected)->createOne();

        expect(listedAnnouncementKeys('active'))->toBe([FilamentTableRecords::recordKey($announcement)])
            ->and(listedAnnouncementKeys('all'))->toHaveCount(4);
    });

    it('filters the list by type and by audience', function (): void {
        $announcement = listAnnouncementFactory()->ofType(AnnouncementType::Critical)->createOne();
        $withoutTwoFactor = listAnnouncementFactory()
            ->ofType(AnnouncementType::Info)
            ->forAudience(AnnouncementAudience::WithoutTwoFactor)
            ->createOne();

        $testable = announcementsListPage()->set('tableFilters.type', ['value' => AnnouncementType::Critical->value]);
        $byAudience = announcementsListPage()->set('tableFilters.audience', ['value' => AnnouncementAudience::WithoutTwoFactor->value]);

        expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($announcement)])
            ->and(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($byAudience), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($withoutTwoFactor)]);
    });

    it('shows the author first with their email, the type, a deleted author and a missing end date', function (): void {
        $user = createUser();
        listAnnouncementFactory()->ofType(AnnouncementType::Critical)->createdBy($user)->createOne();
        listAnnouncementFactory()->createOne(['created_by' => null, 'ends_at' => null]);

        $testable = announcementsListPage()
            ->assertSee('Critical')
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee('Profile picture of '.$user->name)
            ->assertSee('Deleted user')
            ->assertSee('No end date');

        expect(array_slice(array_keys(FilamentTableRecords::table($testable)->getTable()->getColumns()), 0, 2))
            ->toBe(['creator_picture', 'creator.name']);
    });

    it('shows the category under the title and the audience under how it is shown', function (): void {
        listAnnouncementFactory()
            ->ofCategory(AnnouncementCategory::Maintenance)
            ->forAudience(AnnouncementAudience::WithoutTwoFactor)
            ->createOne();

        announcementsListPage()
            ->assertSeeText('Maintenance')
            ->assertSeeText('Users without two-factor authentication');
    });

    it('does not add queries per row', function (): void {
        listAnnouncementFactory()->count(3)->create();

        countAnnouncementsListQueries();
        $queriesWithFewAnnouncements = countAnnouncementsListQueries();

        listAnnouncementFactory()->count(17)->create();

        expect(countAnnouncementsListQueries())->toBe($queriesWithFewAnnouncements);
    });

    it('lists only the running dialogs on the active dialogs tab and counts them on its badge', function (): void {
        $announcement = listAnnouncementFactory()->asDialog()->active()->createOne();
        $withoutEnd = listAnnouncementFactory()->asDialog()->createOne(['starts_at' => now()->subDay(), 'ends_at' => null]);
        listAnnouncementFactory()->asDialog()->active()->withStatus(AnnouncementStatus::Draft)->createOne();
        listAnnouncementFactory()->asDialog()->active()->withStatus(AnnouncementStatus::InReview)->createOne();
        listAnnouncementFactory()->asDialog()->active()->withStatus(AnnouncementStatus::Rejected)->createOne();
        listAnnouncementFactory()->asDialog()->scheduled()->createOne();
        listAnnouncementFactory()->asDialog()->expired()->createOne();
        listAnnouncementFactory()->active()->createOne();

        $testable = announcementsListPage('active_dialogs');

        expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toEqualCanonicalizing([FilamentTableRecords::recordKey($announcement), FilamentTableRecords::recordKey($withoutEnd)])
            ->and($testable->instance()->getCachedTabs()['active_dialogs']->getBadge())->toBe('2');
    });

    it('filters the list by how announcements are shown', function (): void {
        $announcement = listAnnouncementFactory()->asDialog()->createOne();
        listAnnouncementFactory()->createOne();

        $testable = announcementsListPage()->set('tableFilters.display', ['value' => AnnouncementDisplay::Dialog->value]);

        expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($announcement)]);
    });

    it('filters the list by category and by the corner card presentation', function (): void {
        $announcement = listAnnouncementFactory()->ofCategory(AnnouncementCategory::Security)->createOne();
        $card = listAnnouncementFactory()->asCard()->createOne();
        listAnnouncementFactory()->createOne();

        $testable = announcementsListPage()->set('tableFilters.category', ['value' => AnnouncementCategory::Security->value]);
        $byCard = announcementsListPage()->set('tableFilters.display', ['value' => AnnouncementDisplay::Card->value]);

        expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($announcement)])
            ->and(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($byCard), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($card)]);
    });

    it('filters by the days an announcement is visible, with either side optional', function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;
        $testCase->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00'));

        $announcement = listAnnouncementFactory()->createOne(['starts_at' => '2026-12-05 09:00:00', 'ends_at' => '2026-12-10 09:00:00']);
        $withoutEnd = listAnnouncementFactory()->createOne(['starts_at' => '2026-11-20 09:00:00', 'ends_at' => null]);
        $endedBefore = listAnnouncementFactory()->createOne(['starts_at' => '2026-11-20 09:00:00', 'ends_at' => '2026-11-30 18:00:00']);
        $startsAfter = listAnnouncementFactory()->createOne(['starts_at' => '2026-12-08 09:00:00', 'ends_at' => null]);

        $between = announcementsListPage('all')->set('tableFilters.visible_between', ['visible_from' => '2026-12-01', 'visible_until' => '2026-12-07']);
        $onlyFrom = announcementsListPage('all')->set('tableFilters.visible_between', ['visible_from' => '2026-12-01', 'visible_until' => null]);
        $onlyUntil = announcementsListPage('all')->set('tableFilters.visible_between', ['visible_from' => null, 'visible_until' => '2026-11-25']);

        $sortedKeys = static function (Testable $testable): array {
            $keys = FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class);
            sort($keys);

            return $keys;
        };
        $expectedKeys = static function (Announcement ...$announcements): array {
            $keys = array_map(FilamentTableRecords::recordKey(...), $announcements);
            sort($keys);

            return $keys;
        };

        expect($sortedKeys($between))->toBe($expectedKeys($announcement, $withoutEnd))
            ->and($sortedKeys($onlyFrom))->toBe($expectedKeys($announcement, $withoutEnd, $startsAfter))
            ->and($sortedKeys($onlyUntil))->toBe($expectedKeys($withoutEnd, $endedBefore));
    });

    it('filters the announcements the signed-in administrator created', function (): void {
        $administrator = auth('admin')->user();
        throw_unless($administrator instanceof User, LogicException::class, 'An administrator must be signed in.');

        $announcement = listAnnouncementFactory()->createdBy($administrator)->createOne();
        listAnnouncementFactory()->createOne();
        listAnnouncementFactory()->createOne(['created_by' => null]);

        $testable = announcementsListPage('all')->set('tableFilters.created_by_me', ['isActive' => true]);

        expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toBe([FilamentTableRecords::recordKey($announcement)]);
    });

    it('shows the category of each announcement', function (): void {
        listAnnouncementFactory()->ofCategory(AnnouncementCategory::Maintenance)->createOne();

        announcementsListPage()
            ->assertSee('Category')
            ->assertSee('Maintenance');
    });

    it('shows how each announcement is shown', function (): void {
        listAnnouncementFactory()->asDialog()->createOne();

        announcementsListPage()
            ->assertSee('Shown as')
            ->assertSee('Dialog');
    });
});

it('shows reviewers the pending-review tab with only in-review announcements and an accurate count', function (
    string $locale,
    string $expectedLabel,
): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $originalLocale = app()->getLocale();

    try {
        app()->setLocale($locale);
        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsReviewer);

        $firstPendingAnnouncement = listAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();
        $secondPendingAnnouncement = listAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();
        listAnnouncementFactory()->withStatus(AnnouncementStatus::Draft)->createOne();
        listAnnouncementFactory()->withStatus(AnnouncementStatus::Approved)->createOne();
        listAnnouncementFactory()->withStatus(AnnouncementStatus::Rejected)->createOne();

        $testable = announcementsListPage('pending_review');
        $pendingReviewTab = $testable->instance()->getCachedTabs()['pending_review'];

        expect($pendingReviewTab->getLabel())->toBe($expectedLabel)
            ->and($pendingReviewTab->getBadge())->toBe('2')
            ->and(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
            ->toEqualCanonicalizing([
                FilamentTableRecords::recordKey($firstPendingAnnouncement),
                FilamentTableRecords::recordKey($secondPendingAnnouncement),
            ]);
    } finally {
        app()->setLocale($originalLocale);
    }
})->with([
    'English' => ['en', 'Pending review'],
    'Spanish' => ['es', 'Pendientes de revisión'],
]);

describe('in several languages', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('marks the languages an announcement is not translated into', function (): void {
        $translatedAnnouncement = listAnnouncementFactory()
            ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Scheduled maintenance', 'body' => '<p>Tonight.</p>'])
            ->createOne();
        $untranslatedAnnouncement = listAnnouncementFactory()->createOne();
        $languagesColumn = FilamentTableRecords::table(announcementsListPage())->getTable()->getColumn('languages');

        throw_unless($languagesColumn instanceof TextColumn, LogicException::class, 'The list has no languages column.');

        expect($languagesColumn->record($translatedAnnouncement)->getColor('en'))->toBe('success')
            ->and($languagesColumn->record($untranslatedAnnouncement)->getColor('en'))->toBe('gray')
            ->and($languagesColumn->record($untranslatedAnnouncement)->getColor('es'))->toBe('success');
    });

    it('finds an announcement by its title in any language', function (): void {
        $translatedAnnouncement = listAnnouncementFactory()
            ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Scheduled maintenance', 'body' => '<p>Tonight.</p>'])
            ->createOne(['title' => ['es' => 'Mantenimiento programado']]);
        listAnnouncementFactory()->createOne(['title' => ['es' => 'Otro anuncio']]);

        foreach (['scheduled MAINTENANCE', 'mantenimiento'] as $search) {
            $testable = announcementsListPage()->set('tableSearch', $search);

            expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
                ->toBe([(string) $translatedAnnouncement->id]);
        }
    });

    it('sorts by the title in the panel language, or the title an untranslated announcement has', function (): void {
        $originalLocale = app()->getLocale();

        try {
            app()->setLocale(PreferredLocale::ENGLISH->value);
            $zebra = listAnnouncementFactory()
                ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Zebra crossing', 'body' => '<p>Zebra.</p>'])
                ->createOne(['title' => ['es' => 'Alfa paso de cebra']]);
            $middle = listAnnouncementFactory()->createOne(['title' => ['es' => 'Mitad sin traducir']]);
            $apple = listAnnouncementFactory()
                ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Apple harvest', 'body' => '<p>Apple.</p>'])
                ->createOne(['title' => ['es' => 'Zeta cosecha']]);

            $testable = announcementsListPage()->call('sortTable', 'title');

            expect(FilamentTableRecords::visibleRecordKeys(FilamentTableRecords::table($testable), Announcement::class))
                ->toBe(array_map(fn (Announcement $announcement): string => (string) $announcement->id, [$apple, $middle, $zebra]));
        } finally {
            app()->setLocale($originalLocale);
        }
    });
});
