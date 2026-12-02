<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementPerformanceOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The stat cards of the performance overview of the given announcement, keyed by their label.
 *
 * @return array<string, Stat>
 */
function announcementPerformanceStats(Announcement $announcement): array
{
    $component = Livewire::test(AnnouncementPerformanceOverview::class, ['record' => $announcement])->instance();

    throw_unless($component instanceof AnnouncementPerformanceOverview, LogicException::class, 'The performance widget did not mount.');

    $statsMethod = new ReflectionMethod(StatsOverviewWidget::class, 'getCachedStats');
    $stats = $statsMethod->invoke($component);

    throw_unless(is_array($stats), LogicException::class, 'The widget must return its stat cards.');

    $statsByLabel = [];

    foreach ($stats as $stat) {
        throw_unless($stat instanceof Stat, LogicException::class, 'Every card of the widget must be a stat.');

        $label = $stat->getLabel();

        throw_unless(is_string($label), LogicException::class, 'Every card of the widget must have a plain label.');

        $statsByLabel[$label] = $stat;
    }

    return $statsByLabel;
}

/**
 * The announcement factory, typed for static analysis.
 */
function performanceAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

/**
 * Record that the given user closed the announcement at the given moment.
 */
function recordPerformanceDismissal(Announcement $announcement, User $user, string $closedAt): void
{
    DB::table('announcement_dismissals')->insert([
        'announcement_id' => $announcement->id,
        'user_id' => $user->id,
        'created_at' => CarbonImmutable::parse($closedAt),
    ]);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
});

describe('with the announcements manager role', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsManager);
    });

    it('shows a running announcement, its closes per day and the share of its audience that closed it', function (): void {
        $announcement = performanceAnnouncementFactory()->createOne([
            'audience' => AnnouncementAudience::Authenticated,
            'starts_at' => '2026-06-13 09:00:00',
            'ends_at' => '2026-06-18 12:00:00',
        ]);

        while (User::query()->count() < 10) {
            createUser();
        }

        [$firstUser, $secondUser] = User::query()->orderBy('id')->limit(2)->get()->all();
        recordPerformanceDismissal($announcement, $firstUser, '2026-06-13 10:00:00');
        recordPerformanceDismissal($announcement, $secondUser, '2026-06-15 08:00:00');

        $stats = announcementPerformanceStats($announcement);

        expect($stats['Visibility']->getValue())->toBe('Visible')
            ->and($stats['Visibility']->getDescription())->toBe('Ends 3 days from now')
            ->and($stats['Visibility']->getColor())->toBe('success')
            ->and($stats['Closes']->getValue())->toBe(2)
            ->and($stats['Closes']->getDescription())->toBe('Per day, over the last 3 days')
            ->and($stats['Closes']->getChart())->toBe([1.0, 0.0, 1.0])
            ->and($stats['Reach']->getValue())->toBe('20%')
            ->and($stats['Reach']->getDescription())->toBe('2 of 10 users in its audience closed it');
    });

    it('says when and why an announcement is not shown now', function (string $state, string $value, string $description): void {
        $announcement = match ($state) {
            'draft' => performanceAnnouncementFactory()->active()->withStatus(AnnouncementStatus::Draft)->createOne(),
            'scheduled' => performanceAnnouncementFactory()->createOne(['starts_at' => '2026-06-17 12:00:00', 'ends_at' => null]),
            'ended' => performanceAnnouncementFactory()->createOne(['starts_at' => '2026-06-01 12:00:00', 'ends_at' => '2026-06-08 12:00:00']),
            'without end' => performanceAnnouncementFactory()->createOne(['starts_at' => '2026-06-14 12:00:00', 'ends_at' => null]),
            default => throw new LogicException('Unknown state.'),
        };

        $visibility = announcementPerformanceStats($announcement)['Visibility'];

        expect($visibility->getValue())->toBe($value)
            ->and($visibility->getDescription())->toBe($description);
    })->with([
        'a draft' => ['draft', 'Not shown', 'Status: Draft'],
        'a scheduled announcement' => ['scheduled', 'Scheduled', 'Starts 2 days from now'],
        'an ended announcement' => ['ended', 'Ended', 'Ended 1 week ago'],
        'a running announcement without end' => ['without end', 'Visible', 'No end date'],
    ]);

    it('counts only the closes of this announcement and charts at most the last 30 days', function (): void {
        $announcement = performanceAnnouncementFactory()->createOne(['starts_at' => '2026-04-01 12:00:00', 'ends_at' => null]);
        $otherAnnouncement = performanceAnnouncementFactory()->createOne();
        recordPerformanceDismissal($announcement, createUser(), '2026-05-10 12:00:00');
        recordPerformanceDismissal($otherAnnouncement, createUser(), '2026-06-15 08:00:00');

        $closes = announcementPerformanceStats($announcement)['Closes'];

        expect($closes->getValue())->toBe(1)
            ->and($closes->getDescription())->toBe('Per day, over the last 30 days')
            ->and($closes->getChart())->toBe(array_fill(0, 30, 0.0));
    });

    it('says when nobody closed the announcement yet', function (): void {
        $closes = announcementPerformanceStats(performanceAnnouncementFactory()->createOne())['Closes'];

        expect($closes->getValue())->toBe(0)
            ->and($closes->getDescription())->toBe('Nobody has closed it yet');
    });

    it('shows no reach for the guest banner, which guests close in their browser', function (): void {
        $reach = announcementPerformanceStats(performanceAnnouncementFactory()->asBanner()->createOne())['Reach'];

        expect($reach->getValue())->toBe('—')
            ->and($reach->getDescription())->toBe('Guests close it in their browser, so it is not counted');
    });

    it('shows no reach without dividing by zero when its audience has no users', function (): void {
        $announcement = performanceAnnouncementFactory()->createOne(['audience' => AnnouncementAudience::WithoutTwoFactor]);
        User::query()->update(['two_factor_confirmed_at' => now()]);

        $reach = announcementPerformanceStats($announcement)['Reach'];

        expect($reach->getValue())->toBe('—')
            ->and($reach->getDescription())->toBe('Its audience has no users yet');
    });
});

it('is hidden from an administrator who cannot view announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminPostsReader);

    expect(AnnouncementPerformanceOverview::canView())->toBeFalse();
});
