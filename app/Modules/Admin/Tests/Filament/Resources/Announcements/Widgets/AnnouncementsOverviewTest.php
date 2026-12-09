<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementsOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\WidgetStats;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use Carbon\CarbonImmutable;
use Tests\TestCase;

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
        AnnouncementTestData::factory()->active()->count(2)->create();
        AnnouncementTestData::factory()->active()->asDialog()->createOne();
        AnnouncementTestData::factory()->active()->withStatus(AnnouncementStatus::Draft)->createOne();
        AnnouncementTestData::factory()->scheduled()->createOne();
        AnnouncementTestData::factory()->expired()->createOne();

        $visibleNow = WidgetStats::byLabel(AnnouncementsOverview::class)['Visible now'];

        expect($visibleNow->getValue())->toBe(3)
            ->and($visibleNow->getDescription())->toBe('Notice stack: 2 · Dialog: 1')
            ->and($visibleNow->getColor())->toBe('success');
    });

    it('says when no approved announcement is shown now', function (): void {
        AnnouncementTestData::factory()->active()->withStatus(AnnouncementStatus::InReview)->createOne();

        $visibleNow = WidgetStats::byLabel(AnnouncementsOverview::class)['Visible now'];

        expect($visibleNow->getValue())->toBe(0)
            ->and($visibleNow->getDescription())->toBe('No approved announcement is shown now');
    });

    it('names the next approved announcement starting within seven days and leaves out later ones and drafts', function (): void {
        AnnouncementTestData::factory()->createOne(['title' => 'Later this week', 'starts_at' => now()->addDays(5)]);
        AnnouncementTestData::factory()->createOne(['title' => 'Tomorrow', 'starts_at' => now()->addDay()]);
        AnnouncementTestData::factory()->createOne(['title' => 'Next month', 'starts_at' => now()->addMonth()]);
        AnnouncementTestData::factory()->withStatus(AnnouncementStatus::Draft)->createOne(['title' => 'A draft', 'starts_at' => now()->addHour()]);

        $startingSoon = WidgetStats::byLabel(AnnouncementsOverview::class)['Starting soon'];

        expect($startingSoon->getValue())->toBe(2)
            ->and($startingSoon->getDescription())->toBe('Next: Tomorrow, 1 day from now');
    });

    it('counts the closes of the last seven days per day and names the most closed announcement', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne(['title' => 'Survey']);
        $maintenance = AnnouncementTestData::factory()->createOne(['title' => 'Maintenance']);

        AnnouncementTestData::recordDismissal($announcement, createUser(), CarbonImmutable::parse('2026-06-09 00:00:00'));
        AnnouncementTestData::recordDismissal($announcement, createUser(), CarbonImmutable::parse('2026-06-15 23:59:59'));
        AnnouncementTestData::recordDismissal($maintenance, createUser(), CarbonImmutable::parse('2026-06-15 08:00:00'));
        AnnouncementTestData::recordDismissal($maintenance, createUser(), CarbonImmutable::parse('2026-06-08 23:59:59'));

        $dismissals = WidgetStats::byLabel(AnnouncementsOverview::class)['Closes in 7 days'];

        expect($dismissals->getValue())->toBe(3)
            ->and($dismissals->getDescription())->toBe('Most closed: Survey')
            ->and($dismissals->getChart())->toBe([1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 2.0]);
    });

    it('counts the button clicks of the last seven days per day and names the newest of the most clicked announcements', function (): void {
        $announcement = AnnouncementTestData::factory()->withButton()->createOne(['title' => 'Survey']);
        $maintenance = AnnouncementTestData::factory()->withButton()->createOne(['title' => 'Maintenance']);

        $announcement->clickedBy()->attach(createUser(), ['created_at' => CarbonImmutable::parse('2026-06-09 00:00:00')]);
        $announcement->clickedBy()->attach(createUser(), ['created_at' => CarbonImmutable::parse('2026-06-08 23:59:59')]);
        $maintenance->clickedBy()->attach(createUser(), ['created_at' => CarbonImmutable::parse('2026-06-15 23:59:59')]);
        AnnouncementTestData::recordDismissal($announcement, createUser(), CarbonImmutable::parse('2026-06-15 08:00:00'));

        $clicks = WidgetStats::byLabel(AnnouncementsOverview::class)['Clicks in 7 days'];

        expect($clicks->getValue())->toBe(2)
            ->and($clicks->getDescription())->toBe('Most clicked: Maintenance')
            ->and($clicks->getChart())->toBe([1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0]);
    });

    it('says when nobody clicked an announcement button this week', function (): void {
        $announcement = AnnouncementTestData::factory()->withButton()->createOne();
        $announcement->clickedBy()->attach(createUser(), ['created_at' => CarbonImmutable::parse('2026-06-01 12:00:00')]);

        $clicks = WidgetStats::byLabel(AnnouncementsOverview::class)['Clicks in 7 days'];

        expect($clicks->getValue())->toBe(0)
            ->and($clicks->getDescription())->toBe('No user clicked an announcement button this week')
            ->and($clicks->getChart())->toBe(array_fill(0, 7, 0.0));
    });

    it('hides the review stat from a manager who cannot review', function (): void {
        expect(WidgetStats::byLabel(AnnouncementsOverview::class))->toHaveKeys(['Visible now', 'Starting soon', 'Closes in 7 days', 'Clicks in 7 days'])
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
        $announcement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
        AnnouncementTestData::recordSubmission($announcement, CarbonImmutable::now()->subDays(5));
        AnnouncementTestData::recordSubmission($announcement, CarbonImmutable::now()->subDays(3), AnnouncementReviewAction::Resubmitted);

        $recentAnnouncement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
        AnnouncementTestData::recordSubmission($recentAnnouncement, CarbonImmutable::now()->subHour());

        $pendingReview = WidgetStats::byLabel(AnnouncementsOverview::class)['Waiting for review'];

        expect($pendingReview->getValue())->toBe(2)
            ->and($pendingReview->getDescription())->toBe('The oldest has waited 3 days')
            ->and($pendingReview->getColor())->toBe('warning');
    });

    it('stays neutral while every announcement in review is recent', function (): void {
        $announcement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
        AnnouncementTestData::recordSubmission($announcement, CarbonImmutable::now()->subDay());

        expect(WidgetStats::byLabel(AnnouncementsOverview::class)['Waiting for review']->getColor())->toBe('gray');
    });

    it('says when nothing waits for review', function (): void {
        $pendingReview = WidgetStats::byLabel(AnnouncementsOverview::class)['Waiting for review'];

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
