<?php

declare(strict_types=1);

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Models\User;
use App\Modules\User\Modules\TwoFactor\Enums\TwoFactorStatus;

/**
 * The ids of the announcements the given visitor sees, in display order.
 *
 * @return list<int>
 */
function visibleAnnouncementIds(?User $user): array
{
    return array_values(Announcement::query()
        ->visibleTo($user)
        ->get()
        ->map(fn (Announcement $announcement): int => $announcement->id)
        ->all());
}

/**
 * The ids of announcements available to the given visitor, whether or not they dismissed them.
 *
 * @return list<int>
 */
function availableAnnouncementIds(?User $user): array
{
    return array_values(Announcement::query()
        ->availableTo($user)
        ->orderBy('id')
        ->get()
        ->map(fn (Announcement $announcement): int => $announcement->id)
        ->all());
}

/**
 * The ids of the announcements the given visitor is shown, capped per presentation, in display order.
 *
 * @return list<int>
 */
function shownAnnouncementIds(?User $user): array
{
    return array_values(Announcement::shownTo($user)
        ->map(fn (Announcement $announcement): int => $announcement->id)
        ->all());
}

/**
 * A user whose two-factor setup is in the given state.
 */
function createUserWithTwoFactorStatus(TwoFactorStatus $twoFactorStatus): User
{
    /** @var UserFactory $factory */
    $factory = User::factory();

    return match ($twoFactorStatus) {
        TwoFactorStatus::Disabled => $factory->createOne(),
        TwoFactorStatus::Pending => $factory->twoFactorPending()->createOne(),
        TwoFactorStatus::Confirmed => $factory->twoFactorConfirmed()->createOne(),
    };
}

it('shows a guest only the active banners', function (): void {
    $announcement = AnnouncementTestData::factory()->active()->asBanner()->createOne();
    AnnouncementTestData::factory()->scheduled()->asBanner()->createOne();
    AnnouncementTestData::factory()->expired()->asBanner()->createOne();
    AnnouncementTestData::factory()->active()->createOne();
    AnnouncementTestData::factory()->active()->asCard()->createOne();
    AnnouncementTestData::factory()->active()->asDialog()->createOne();

    expect(visibleAnnouncementIds(null))->toBe([$announcement->id])
        ->and(availableAnnouncementIds(null))->toBe([$announcement->id]);
});

it('never shows a banner to a signed-in user', function (): void {
    AnnouncementTestData::factory()->active()->asBanner()->createOne();
    $announcement = AnnouncementTestData::factory()->active()->createOne();
    $user = createUser();

    expect(visibleAnnouncementIds($user))->toBe([$announcement->id])
        ->and(availableAnnouncementIds($user))->toBe([$announcement->id]);
});

it('makes only approved announcements available and visible to guests and signed-in users', function (AnnouncementStatus $announcementStatus): void {
    $announcement = AnnouncementTestData::factory()->asBanner()->withStatus(AnnouncementStatus::Approved)->createOne();
    AnnouncementTestData::factory()->asBanner()->withStatus($announcementStatus)->createOne();
    $toast = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::Approved)->createOne();
    AnnouncementTestData::factory()->withStatus($announcementStatus)->createOne();
    $user = createUser();

    expect(availableAnnouncementIds(null))->toBe([$announcement->id])
        ->and(visibleAnnouncementIds(null))->toBe([$announcement->id])
        ->and(availableAnnouncementIds($user))->toBe([$toast->id])
        ->and(visibleAnnouncementIds($user))->toBe([$toast->id]);
})->with([
    'draft' => AnnouncementStatus::Draft,
    'in review' => AnnouncementStatus::InReview,
    'rejected' => AnnouncementStatus::Rejected,
]);

it('shows an announcement from its start until just before its end, and forever without an end', function (): void {
    $this->freezeTime();
    $announcement = AnnouncementTestData::factory()->createOne(['starts_at' => now(), 'ends_at' => now()->addHour()]);
    $withoutEnd = AnnouncementTestData::factory()->createOne(['starts_at' => now()->subYear(), 'ends_at' => null]);
    AnnouncementTestData::factory()->createOne(['starts_at' => now()->subDay(), 'ends_at' => now()]);

    expect(visibleAnnouncementIds(createUser()))->toEqualCanonicalizing([$announcement->id, $withoutEnd->id]);
});

it('shows each audience only to the users it targets', function (TwoFactorStatus $twoFactorStatus, bool $seesWithoutTwoFactor): void {
    $user = createUserWithTwoFactorStatus($twoFactorStatus);
    $announcement = AnnouncementTestData::factory()->forAudience(AnnouncementAudience::All)->createOne();
    $forSignedIn = AnnouncementTestData::factory()->forAudience(AnnouncementAudience::Authenticated)->createOne();
    $forWithoutTwoFactor = AnnouncementTestData::factory()->forAudience(AnnouncementAudience::WithoutTwoFactor)->createOne();

    $expectedIds = [$announcement->id, $forSignedIn->id];

    if ($seesWithoutTwoFactor) {
        $expectedIds[] = $forWithoutTwoFactor->id;
    }

    expect(visibleAnnouncementIds($user))->toEqualCanonicalizing($expectedIds);
})->with([
    'without two-factor' => [TwoFactorStatus::Disabled, true],
    'with pending two-factor' => [TwoFactorStatus::Pending, true],
    'with confirmed two-factor' => [TwoFactorStatus::Confirmed, false],
]);

it('hides a dismissed announcement only from the user who dismissed it', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();
    $dismissingUser = createUser();
    $otherUser = createUser();
    $announcement->dismissedBy()->attach($dismissingUser, ['created_at' => now()]);

    expect(visibleAnnouncementIds($dismissingUser))
        ->toBeEmpty()
        ->and(availableAnnouncementIds($dismissingUser))->toBe([$announcement->id])
        ->and(visibleAnnouncementIds($otherUser))->toBe([$announcement->id]);
});

it('orders the visible announcements by severity and then by the most recent start', function (): void {
    $announcement = AnnouncementTestData::factory()->ofType(AnnouncementType::Info)->createOne(['starts_at' => now()->subDays(3)]);
    $recentInfo = AnnouncementTestData::factory()->ofType(AnnouncementType::Info)->createOne(['starts_at' => now()->subDay()]);
    $warning = AnnouncementTestData::factory()->ofType(AnnouncementType::Warning)->createOne(['starts_at' => now()->subDays(5)]);
    $critical = AnnouncementTestData::factory()->ofType(AnnouncementType::Critical)->createOne(['starts_at' => now()->subDays(9)]);

    expect(visibleAnnouncementIds(createUser()))->toBe([$critical->id, $warning->id, $recentInfo->id, $announcement->id]);
});

it('shows a user at most one dialog, three toasts and one card, the most severe first', function (): void {
    $infoDialog = AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Info)->createOne();
    $criticalDialog = AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Critical)->createOne();
    AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Warning)->createOne();
    $toastIds = array_map(
        fn (int $daysAgo): int => AnnouncementTestData::factory()
            ->ofType(AnnouncementType::Info)
            ->createOne(['starts_at' => now()->subDays($daysAgo)])
            ->id,
        [1, 2, 3, 4, 5],
    );
    $card = AnnouncementTestData::factory()->asCard()->ofType(AnnouncementType::Warning)->createOne();
    AnnouncementTestData::factory()->asCard()->ofType(AnnouncementType::Info)->createOne();
    AnnouncementTestData::factory()->asBanner()->ofType(AnnouncementType::Critical)->createOne();

    $shownAnnouncements = Announcement::shownTo(createUser());

    expect(shownAnnouncementIds(createUser()))->toBe([
        $criticalDialog->id,
        $card->id,
        ...array_slice($toastIds, 0, 3),
    ])
        ->and($shownAnnouncements->countBy(fn (Announcement $announcement): string => $announcement->display->value)->all())
        ->toEqual(['dialog' => 1, 'card' => 1, 'toast' => 3])
        ->and($shownAnnouncements->pluck('id'))->not->toContain($infoDialog->id)
        ->and($shownAnnouncements->every(fn (Announcement $announcement): bool => $announcement->relationLoaded('media')))->toBeTrue();
});

it('shows a guest only the most severe banner', function (): void {
    AnnouncementTestData::factory()->asBanner()->ofType(AnnouncementType::Info)->createOne();
    $announcement = AnnouncementTestData::factory()->asBanner()->ofType(AnnouncementType::Critical)->createOne();
    AnnouncementTestData::factory()->ofType(AnnouncementType::Critical)->createOne();

    expect(shownAnnouncementIds(null))->toBe([$announcement->id]);
});

it('stops showing an announcement the user dismissed and lets the next one of its presentation in', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Critical)->createOne();
    $nextDialog = AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Info)->createOne();

    expect(shownAnnouncementIds($user))->toBe([$announcement->id]);

    $announcement->dismissedBy()->attach($user, ['created_at' => now()]);

    expect(shownAnnouncementIds($user))->toBe([$nextDialog->id]);
});
