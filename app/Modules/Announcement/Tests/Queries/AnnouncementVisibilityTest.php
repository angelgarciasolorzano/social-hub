<?php

declare(strict_types=1);

use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\User\Database\Factories\UserFactory;
use App\User\Models\User;
use App\User\Modules\TwoFactor\Enums\TwoFactorStatus;

/**
 * The announcement factory, typed for static analysis.
 */
function visibilityAnnouncementFactory(): AnnouncementFactory
{
    /** @var AnnouncementFactory $factory */
    $factory = Announcement::factory();

    return $factory;
}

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
    $announcement = visibilityAnnouncementFactory()->active()->asBanner()->createOne();
    visibilityAnnouncementFactory()->scheduled()->asBanner()->createOne();
    visibilityAnnouncementFactory()->expired()->asBanner()->createOne();
    visibilityAnnouncementFactory()->active()->createOne();
    visibilityAnnouncementFactory()->active()->asCard()->createOne();
    visibilityAnnouncementFactory()->active()->asDialog()->createOne();

    expect(visibleAnnouncementIds(null))->toBe([$announcement->id])
        ->and(availableAnnouncementIds(null))->toBe([$announcement->id]);
});

it('never shows a banner to a signed-in user', function (): void {
    visibilityAnnouncementFactory()->active()->asBanner()->createOne();
    $announcement = visibilityAnnouncementFactory()->active()->createOne();
    $user = createUser();

    expect(visibleAnnouncementIds($user))->toBe([$announcement->id])
        ->and(availableAnnouncementIds($user))->toBe([$announcement->id]);
});

it('makes only approved announcements available and visible to guests and signed-in users', function (AnnouncementStatus $announcementStatus): void {
    $announcement = visibilityAnnouncementFactory()->asBanner()->withStatus(AnnouncementStatus::Approved)->createOne();
    visibilityAnnouncementFactory()->asBanner()->withStatus($announcementStatus)->createOne();
    $toast = visibilityAnnouncementFactory()->withStatus(AnnouncementStatus::Approved)->createOne();
    visibilityAnnouncementFactory()->withStatus($announcementStatus)->createOne();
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
    $announcement = visibilityAnnouncementFactory()->createOne(['starts_at' => now(), 'ends_at' => now()->addHour()]);
    $withoutEnd = visibilityAnnouncementFactory()->createOne(['starts_at' => now()->subYear(), 'ends_at' => null]);
    visibilityAnnouncementFactory()->createOne(['starts_at' => now()->subDay(), 'ends_at' => now()]);

    expect(visibleAnnouncementIds(createUser()))->toEqualCanonicalizing([$announcement->id, $withoutEnd->id]);
});

it('shows each audience only to the users it targets', function (TwoFactorStatus $twoFactorStatus, bool $seesWithoutTwoFactor): void {
    $user = createUserWithTwoFactorStatus($twoFactorStatus);
    $announcement = visibilityAnnouncementFactory()->forAudience(AnnouncementAudience::All)->createOne();
    $forSignedIn = visibilityAnnouncementFactory()->forAudience(AnnouncementAudience::Authenticated)->createOne();
    $forWithoutTwoFactor = visibilityAnnouncementFactory()->forAudience(AnnouncementAudience::WithoutTwoFactor)->createOne();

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
    $announcement = visibilityAnnouncementFactory()->createOne();
    $dismissingUser = createUser();
    $otherUser = createUser();
    $announcement->dismissedBy()->attach($dismissingUser, ['created_at' => now()]);

    expect(visibleAnnouncementIds($dismissingUser))
        ->toBeEmpty()
        ->and(availableAnnouncementIds($dismissingUser))->toBe([$announcement->id])
        ->and(visibleAnnouncementIds($otherUser))->toBe([$announcement->id]);
});

it('orders the visible announcements by severity and then by the most recent start', function (): void {
    $announcement = visibilityAnnouncementFactory()->ofType(AnnouncementType::Info)->createOne(['starts_at' => now()->subDays(3)]);
    $recentInfo = visibilityAnnouncementFactory()->ofType(AnnouncementType::Info)->createOne(['starts_at' => now()->subDay()]);
    $warning = visibilityAnnouncementFactory()->ofType(AnnouncementType::Warning)->createOne(['starts_at' => now()->subDays(5)]);
    $critical = visibilityAnnouncementFactory()->ofType(AnnouncementType::Critical)->createOne(['starts_at' => now()->subDays(9)]);

    expect(visibleAnnouncementIds(createUser()))->toBe([$critical->id, $warning->id, $recentInfo->id, $announcement->id]);
});

it('shows a user at most one dialog, three toasts and one card, the most severe first', function (): void {
    $infoDialog = visibilityAnnouncementFactory()->asDialog()->ofType(AnnouncementType::Info)->createOne();
    $criticalDialog = visibilityAnnouncementFactory()->asDialog()->ofType(AnnouncementType::Critical)->createOne();
    visibilityAnnouncementFactory()->asDialog()->ofType(AnnouncementType::Warning)->createOne();
    $toastIds = array_map(
        fn (int $daysAgo): int => visibilityAnnouncementFactory()
            ->ofType(AnnouncementType::Info)
            ->createOne(['starts_at' => now()->subDays($daysAgo)])
            ->id,
        [1, 2, 3, 4, 5],
    );
    $card = visibilityAnnouncementFactory()->asCard()->ofType(AnnouncementType::Warning)->createOne();
    visibilityAnnouncementFactory()->asCard()->ofType(AnnouncementType::Info)->createOne();
    visibilityAnnouncementFactory()->asBanner()->ofType(AnnouncementType::Critical)->createOne();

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
    visibilityAnnouncementFactory()->asBanner()->ofType(AnnouncementType::Info)->createOne();
    $announcement = visibilityAnnouncementFactory()->asBanner()->ofType(AnnouncementType::Critical)->createOne();
    visibilityAnnouncementFactory()->ofType(AnnouncementType::Critical)->createOne();

    expect(shownAnnouncementIds(null))->toBe([$announcement->id]);
});

it('stops showing an announcement the user dismissed and lets the next one of its presentation in', function (): void {
    $user = createUser();
    $announcement = visibilityAnnouncementFactory()->asDialog()->ofType(AnnouncementType::Critical)->createOne();
    $nextDialog = visibilityAnnouncementFactory()->asDialog()->ofType(AnnouncementType::Info)->createOne();

    expect(shownAnnouncementIds($user))->toBe([$announcement->id]);

    $announcement->dismissedBy()->attach($user, ['created_at' => now()]);

    expect(shownAnnouncementIds($user))->toBe([$nextDialog->id]);
});
