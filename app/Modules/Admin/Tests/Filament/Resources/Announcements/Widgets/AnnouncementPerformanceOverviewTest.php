<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementPerformanceOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\WidgetStats;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Models\User;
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

    it('shows a running announcement, its closes per day and the share of its audience that closed it', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne([
            'audience' => AnnouncementAudience::Authenticated,
            'starts_at' => '2026-06-13 09:00:00',
            'ends_at' => '2026-06-18 12:00:00',
        ]);

        while (User::query()->count() < 10) {
            createUser();
        }

        [$firstUser, $secondUser] = User::query()->orderBy('id')->limit(2)->get()->all();
        AnnouncementTestData::recordDismissal($announcement, $firstUser, CarbonImmutable::parse('2026-06-13 10:00:00'));
        AnnouncementTestData::recordDismissal($announcement, $secondUser, CarbonImmutable::parse('2026-06-15 08:00:00'));

        $stats = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement]);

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
            'draft' => AnnouncementTestData::factory()->active()->withStatus(AnnouncementStatus::Draft)->createOne(),
            'scheduled' => AnnouncementTestData::factory()->createOne(['starts_at' => '2026-06-17 12:00:00', 'ends_at' => null]),
            'ended' => AnnouncementTestData::factory()->createOne(['starts_at' => '2026-06-01 12:00:00', 'ends_at' => '2026-06-08 12:00:00']),
            'without end' => AnnouncementTestData::factory()->createOne(['starts_at' => '2026-06-14 12:00:00', 'ends_at' => null]),
            default => throw new LogicException('Unknown state.'),
        };

        $visibility = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement])['Visibility'];

        expect($visibility->getValue())->toBe($value)
            ->and($visibility->getDescription())->toBe($description);
    })->with([
        'a draft' => ['draft', 'Not shown', 'Status: Draft'],
        'a scheduled announcement' => ['scheduled', 'Scheduled', 'Starts 2 days from now'],
        'an ended announcement' => ['ended', 'Ended', 'Ended 1 week ago'],
        'a running announcement without end' => ['without end', 'Visible', 'No end date'],
    ]);

    it('counts only the closes of this announcement and charts at most the last 30 days', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne(['starts_at' => '2026-04-01 12:00:00', 'ends_at' => null]);
        $otherAnnouncement = AnnouncementTestData::factory()->createOne();
        AnnouncementTestData::recordDismissal($announcement, createUser(), CarbonImmutable::parse('2026-05-10 12:00:00'));
        AnnouncementTestData::recordDismissal($otherAnnouncement, createUser(), CarbonImmutable::parse('2026-06-15 08:00:00'));

        $closes = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement])['Closes'];

        expect($closes->getValue())->toBe(1)
            ->and($closes->getDescription())->toBe('Per day, over the last 30 days')
            ->and($closes->getChart())->toBe(array_fill(0, 30, 0.0));
    });

    it('says when nobody closed the announcement yet', function (): void {
        $closes = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => AnnouncementTestData::factory()->createOne()])['Closes'];

        expect($closes->getValue())->toBe(0)
            ->and($closes->getDescription())->toBe('Nobody has closed it yet');
    });

    it('shows no reach for the guest banner, which guests close in their browser', function (): void {
        $reach = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => AnnouncementTestData::factory()->asBanner()->createOne()])['Reach'];

        expect($reach->getValue())->toBe('—')
            ->and($reach->getDescription())->toBe('Guests close it in their browser, so it is not counted');
    });

    it('shows no reach without dividing by zero when its audience has no users', function (): void {
        $announcement = AnnouncementTestData::factory()->createOne(['audience' => AnnouncementAudience::WithoutTwoFactor]);
        User::query()->update(['two_factor_confirmed_at' => now()]);

        $reach = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement])['Reach'];

        expect($reach->getValue())->toBe('—')
            ->and($reach->getDescription())->toBe('Its audience has no users yet');
    });

    it('shows the clicks on the button per day and the share of its audience that clicked it', function (): void {
        $announcement = AnnouncementTestData::factory()->withButton()->createOne([
            'audience' => AnnouncementAudience::Authenticated,
            'starts_at' => '2026-06-13 09:00:00',
            'ends_at' => '2026-06-18 12:00:00',
        ]);
        $otherAnnouncement = AnnouncementTestData::factory()->withButton()->createOne();

        while (User::query()->count() < 4) {
            createUser();
        }

        [$firstUser, $secondUser] = User::query()->orderBy('id')->limit(2)->get()->all();
        $announcement->clickedBy()->attach($firstUser, ['created_at' => CarbonImmutable::parse('2026-06-13 10:00:00')]);
        $announcement->clickedBy()->attach($secondUser, ['created_at' => CarbonImmutable::parse('2026-06-15 08:00:00')]);
        $otherAnnouncement->clickedBy()->attach($firstUser, ['created_at' => CarbonImmutable::parse('2026-06-14 08:00:00')]);

        $stats = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement]);

        expect($stats['Button clicks']->getValue())->toBe(2)
            ->and($stats['Button clicks']->getDescription())->toBe('50% of its audience clicked the button (2 of 4 users)')
            ->and($stats['Button clicks']->getChart())->toBe([1.0, 0.0, 1.0])
            ->and($stats['Closes']->getValue())->toBe(0)
            ->and($stats['Reach']->getValue())->toBe('0%');
    });

    it('says when nobody clicked the button yet, also when its audience has no users', function (string $audience): void {
        $announcement = AnnouncementTestData::factory()->withButton()->createOne(['audience' => AnnouncementAudience::from($audience)]);
        User::query()->update(['two_factor_confirmed_at' => now()]);

        $clicks = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement])['Button clicks'];

        expect($clicks->getValue())->toBe(0)
            ->and($clicks->getDescription())->toBe('Nobody has clicked the button yet');
    })->with([
        'an audience with users' => [AnnouncementAudience::All->value],
        'an audience without users' => [AnnouncementAudience::WithoutTwoFactor->value],
    ]);

    it('shows no clicks for an announcement without a button or for the guest banner', function (string $presentation, string $description): void {
        $announcement = match ($presentation) {
            'without button' => AnnouncementTestData::factory()->createOne(),
            'guest banner' => AnnouncementTestData::factory()->asBanner()->withButton()->createOne(),
            default => throw new LogicException('Unknown presentation.'),
        };

        $clicks = WidgetStats::byLabel(AnnouncementPerformanceOverview::class, ['record' => $announcement])['Button clicks'];

        expect($clicks->getValue())->toBe('—')
            ->and($clicks->getDescription())->toBe($description)
            ->and($clicks->getChart())->toBeNull();
    })->with([
        'an announcement without a button' => ['without button', 'It has no button'],
        'the guest banner' => ['guest banner', 'Guest clicks are not counted'],
    ]);
});

it('is hidden from an administrator who cannot view announcements', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminPostsReader);

    expect(AnnouncementPerformanceOverview::canView())->toBeFalse();
});
