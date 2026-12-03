<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementsOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementReviewFactory;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The stat cards of the overview, keyed by their label.
 *
 * @return array<string, Stat>
 */
function announcementsOverviewStats(): array
{
    $component = Livewire::test(AnnouncementsOverview::class)->instance();

    throw_unless($component instanceof AnnouncementsOverview, LogicException::class, 'The overview widget did not mount.');

    $statsMethod = new ReflectionMethod(StatsOverviewWidget::class, 'getCachedStats');
    $stats = $statsMethod->invoke($component);

    throw_unless(is_array($stats), LogicException::class, 'The overview must return its stat cards.');

    $statsByLabel = [];

    foreach ($stats as $stat) {
        throw_unless($stat instanceof Stat, LogicException::class, 'Every card of the overview must be a stat.');

        $label = $stat->getLabel();

        throw_unless(is_string($label), LogicException::class, 'Every card of the overview must have a plain label.');

        $statsByLabel[$label] = $stat;
    }

    return $statsByLabel;
}

/**
 * The announcement factory, typed for static analysis.
 */
function overviewAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

/**
 * Record that the announcement was sent for review at the given moment.
 */
function recordOverviewSubmission(
    Announcement $announcement,
    CarbonImmutable $submittedAt,
    AnnouncementReviewAction $announcementReviewAction = AnnouncementReviewAction::Submitted,
): void {
    /** @var AnnouncementReviewFactory $factory */
    $factory = AnnouncementReview::factory();

    $factory->for($announcement)->createOne(['action' => $announcementReviewAction, 'created_at' => $submittedAt]);
}

/**
 * Record that a new user closed the announcement at the given moment.
 */
function recordOverviewDismissal(Announcement $announcement, CarbonImmutable $closedAt): void
{
    DB::table('announcement_dismissals')->insert([
        'announcement_id' => $announcement->id,
        'user_id' => createUser()->id,
        'created_at' => $closedAt,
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

    it('counts only the approved announcements running now, broken down by how they are shown', function (): void {
        overviewAnnouncementFactory()->active()->count(2)->create();
        overviewAnnouncementFactory()->active()->asDialog()->createOne();
        overviewAnnouncementFactory()->active()->withStatus(AnnouncementStatus::Draft)->createOne();
        overviewAnnouncementFactory()->scheduled()->createOne();
        overviewAnnouncementFactory()->expired()->createOne();

        $visibleNow = announcementsOverviewStats()['Visible now'];

        expect($visibleNow->getValue())->toBe(3)
            ->and($visibleNow->getDescription())->toBe('Notice stack: 2 · Dialog: 1')
            ->and($visibleNow->getColor())->toBe('success');
    });

    it('says when no approved announcement is shown now', function (): void {
        overviewAnnouncementFactory()->active()->withStatus(AnnouncementStatus::InReview)->createOne();

        $visibleNow = announcementsOverviewStats()['Visible now'];

        expect($visibleNow->getValue())->toBe(0)
            ->and($visibleNow->getDescription())->toBe('No approved announcement is shown now');
    });

    it('names the next approved announcement starting within seven days and leaves out later ones and drafts', function (): void {
        overviewAnnouncementFactory()->createOne(['title' => 'Later this week', 'starts_at' => now()->addDays(5)]);
        overviewAnnouncementFactory()->createOne(['title' => 'Tomorrow', 'starts_at' => now()->addDay()]);
        overviewAnnouncementFactory()->createOne(['title' => 'Next month', 'starts_at' => now()->addMonth()]);
        overviewAnnouncementFactory()->withStatus(AnnouncementStatus::Draft)->createOne(['title' => 'A draft', 'starts_at' => now()->addHour()]);

        $startingSoon = announcementsOverviewStats()['Starting soon'];

        expect($startingSoon->getValue())->toBe(2)
            ->and($startingSoon->getDescription())->toBe('Next: Tomorrow, 1 day from now');
    });

    it('counts the closes of the last seven days per day and names the most closed announcement', function (): void {
        $announcement = overviewAnnouncementFactory()->createOne(['title' => 'Survey']);
        $maintenance = overviewAnnouncementFactory()->createOne(['title' => 'Maintenance']);

        recordOverviewDismissal($announcement, CarbonImmutable::parse('2026-06-09 00:00:00'));
        recordOverviewDismissal($announcement, CarbonImmutable::parse('2026-06-15 23:59:59'));
        recordOverviewDismissal($maintenance, CarbonImmutable::parse('2026-06-15 08:00:00'));
        recordOverviewDismissal($maintenance, CarbonImmutable::parse('2026-06-08 23:59:59'));

        $dismissals = announcementsOverviewStats()['Closes in 7 days'];

        expect($dismissals->getValue())->toBe(3)
            ->and($dismissals->getDescription())->toBe('Most closed: Survey')
            ->and($dismissals->getChart())->toBe([1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 2.0]);
    });

    it('hides the review stat from a manager who cannot review', function (): void {
        expect(announcementsOverviewStats())->toHaveKeys(['Visible now', 'Starting soon', 'Closes in 7 days'])
            ->not->toHaveKey('Waiting for review');
    });
});

describe('with the announcements reviewer role', function (): void {
    beforeEach(function (): void {
        /** @var TestCase $testCase */
        $testCase = $this;

        AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminAnnouncementsReviewer);
    });

    it('warns when the oldest announcement in review was last submitted two days ago or more', function (): void {
        $announcement = overviewAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();
        recordOverviewSubmission($announcement, CarbonImmutable::now()->subDays(5));
        recordOverviewSubmission($announcement, CarbonImmutable::now()->subDays(3), AnnouncementReviewAction::Resubmitted);

        $recentAnnouncement = overviewAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();
        recordOverviewSubmission($recentAnnouncement, CarbonImmutable::now()->subHour());

        $pendingReview = announcementsOverviewStats()['Waiting for review'];

        expect($pendingReview->getValue())->toBe(2)
            ->and($pendingReview->getDescription())->toBe('The oldest has waited 3 days')
            ->and($pendingReview->getColor())->toBe('warning');
    });

    it('stays neutral while every announcement in review is recent', function (): void {
        $announcement = overviewAnnouncementFactory()->withStatus(AnnouncementStatus::InReview)->createOne();
        recordOverviewSubmission($announcement, CarbonImmutable::now()->subDay());

        expect(announcementsOverviewStats()['Waiting for review']->getColor())->toBe('gray');
    });

    it('says when nothing waits for review', function (): void {
        $pendingReview = announcementsOverviewStats()['Waiting for review'];

        expect($pendingReview->getValue())->toBe(0)
            ->and($pendingReview->getDescription())->toBe('No announcements to review');
    });
});

it('is hidden from an administrator who cannot list announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminPostsReader);

    expect(AnnouncementsOverview::canView())->toBeFalse();
});
