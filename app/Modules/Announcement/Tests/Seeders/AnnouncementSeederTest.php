<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Announcement\Database\Seeders\AnnouncementSeeder;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Tests\TestCase;

const ANNOUNCEMENT_SEEDER_SEED = 2026;

/**
 * The title of an announcement in Spanish, the language every seeded announcement is written in.
 */
function spanishTitleOf(Announcement $announcement): string
{
    $title = $announcement->getTranslation('title', PreferredLocale::SPANISH->value);

    return is_string($title) ? $title : '';
}

/**
 * Seed the announcements after an administrator, regular users and users with two-factor authentication, with a fixed
 * random sequence so the dismissals and clicks are always the same.
 *
 * @return array{administrator: User, usersWithTwoFactor: list<User>}
 */
function seedAnnouncementsWithReaders(TestCase $testCase): array
{
    $testCase->seed(AdminAuthorizationSeeder::class);
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    array_map(fn (int $index): User => createUser(), range(1, 30));
    $usersWithTwoFactor = array_map(fn (int $index): User => createUserWithTwoFactor(), range(1, 5));

    mt_srand(ANNOUNCEMENT_SEEDER_SEED);
    $testCase->seed(AnnouncementSeeder::class);

    return ['administrator' => $user, 'usersWithTwoFactor' => $usersWithTwoFactor];
}

/**
 * Whether an approved announcement already started and is not the guest banner, the only ones users can react to.
 */
function canBeReactedTo(Announcement $announcement): bool
{
    return $announcement->status === AnnouncementStatus::Approved
        && ! $announcement->starts_at->isFuture()
        && $announcement->display !== AnnouncementDisplay::Banner;
}

it('seeds scheduled, running and expired examples as approved announcements', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->where('status', AnnouncementStatus::Approved->value)->scheduled()->count())->toBeGreaterThanOrEqual(1)
        ->and(Announcement::query()->where('status', AnnouncementStatus::Approved->value)->running()->count())->toBeGreaterThanOrEqual(1)
        ->and(Announcement::query()->where('status', AnnouncementStatus::Approved->value)->ended()->count())->toBeGreaterThanOrEqual(1);
});

it('seeds all workflow states with matching chronological history and distinct reviewers', function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    $secondAdministrator = createUser();
    $secondAdministrator->assignRole(AdminRole::Admin->value);

    $this->seed(AnnouncementSeeder::class);

    $draftAnnouncement = Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::DRAFT_WORKFLOW_TITLE)->sole();
    $pendingAnnouncement = Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::PENDING_REVIEW_WORKFLOW_TITLE)->sole();
    $approvedAnnouncement = Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::APPROVED_WORKFLOW_TITLE)->sole();
    $rejectedAnnouncement = Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::REJECTED_WORKFLOW_TITLE)->sole();

    expect($draftAnnouncement->status)->toBe(AnnouncementStatus::Draft)
        ->and($draftAnnouncement->reviews)
        ->toBeEmpty()
        ->and($pendingAnnouncement->status)
        ->toBe(AnnouncementStatus::InReview)
        ->and($pendingAnnouncement->reviews->pluck('action')
            ->all())
        ->toBe([AnnouncementReviewAction::Submitted])
        ->and($pendingAnnouncement->reviews->sole()->reviewed_by)
        ->toBe($pendingAnnouncement->created_by)
        ->and($approvedAnnouncement->status)
        ->toBe(AnnouncementStatus::Approved)
        ->and($approvedAnnouncement->reviews->pluck('action')
            ->all())
        ->toBe([AnnouncementReviewAction::Submitted, AnnouncementReviewAction::Approved]);

    $announcementReview = $approvedAnnouncement->reviews()
        ->where('action', AnnouncementReviewAction::Approved->value)
        ->sole();

    expect($announcementReview->reviewed_by)
        ->toBeIn([$user->id, $secondAdministrator->id])
        ->not->toBe($approvedAnnouncement->created_by)
        ->and($announcementReview->comment)
        ->not->toBeNull()
        ->and($rejectedAnnouncement->status)
        ->toBe(AnnouncementStatus::Rejected)
        ->and($rejectedAnnouncement->reviews->pluck('action')
            ->all())
        ->toBe([AnnouncementReviewAction::Submitted, AnnouncementReviewAction::Rejected]);

    $rejection = $rejectedAnnouncement->reviews()
        ->where('action', AnnouncementReviewAction::Rejected->value)
        ->sole();

    expect($rejection->reviewed_by)
        ->toBeIn([$user->id, $secondAdministrator->id])
        ->not->toBe($rejectedAnnouncement->created_by)
        ->and($rejection->comment)
        ->not->toBeNull();
});

it('seeds the running announcement for users without two-factor with a button', function (): void {
    $this->seed(AnnouncementSeeder::class);

    $announcement = Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::TWO_FACTOR_TITLE)->sole();

    expect($announcement->isRunning())->toBeTrue()
        ->and($announcement->status)->toBe(AnnouncementStatus::Approved)
        ->and($announcement->audience)->toBe(AnnouncementAudience::WithoutTwoFactor)
        ->and($announcement->button_url)->toBe('/setting/two-factor-authentication');
});

it('shows the announcement for users without two-factor as a dialog and keeps running toasts', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::TWO_FACTOR_TITLE)->sole()->display)->toBe(AnnouncementDisplay::Dialog)
        ->and(Announcement::query()->running()->where('display', AnnouncementDisplay::Toast)->exists())->toBeTrue();
});

it('shows a guest only the fixed banner', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::shownTo(null)->map(spanishTitleOf(...))->all())->toBe([AnnouncementSeeder::GUEST_BANNER_TITLE]);
});

it('shows a user without two-factor the dialog, the feed card, the corner card and two toasts', function (): void {
    $this->seed(AnnouncementSeeder::class);

    $shownAnnouncements = Announcement::shownTo(createUser());

    expect($shownAnnouncements->countBy(fn (Announcement $announcement): string => $announcement->display->value)->sortKeys()->all())
        ->toBe(['card' => 1, 'dialog' => 1, 'feed' => 1, 'toast' => 2])
        ->and($shownAnnouncements->map(spanishTitleOf(...))->all())
        ->toContain(AnnouncementSeeder::TWO_FACTOR_TITLE, AnnouncementSeeder::NEWS_CARD_TITLE, AnnouncementSeeder::CORNER_CARD_TITLE, AnnouncementSeeder::APPROVED_WORKFLOW_TITLE);
});

it('never runs two approved announcements with the same title', function (): void {
    $this->seed(AnnouncementSeeder::class);

    $runningTitles = Announcement::query()
        ->running()
        ->where('status', AnnouncementStatus::Approved->value)
        ->get()
        ->pluck('title');

    expect($runningTitles->duplicates())->toBeEmpty();
});

it('seeds the duplicates as drafts that start after they were copied and never end', function (): void {
    $this->seed(AnnouncementSeeder::class);

    $duplicates = Announcement::query()
        ->whereNull('ends_at')
        ->where('status', AnnouncementStatus::Draft->value)
        ->whereNot(fn (Builder $builder): Builder => $builder->whereJsonContainsLocale('title', 'es', AnnouncementSeeder::DRAFT_WORKFLOW_TITLE))
        ->get();

    expect($duplicates)->not->toBeEmpty()
        ->and($duplicates->every(fn (Announcement $announcement): bool => Announcement::query()
            ->whereJsonContainsLocale('title', 'es', $announcement->title)
            ->whereKeyNot($announcement->id)
            ->exists()))->toBeTrue();
});

it('points every internal button to an existing page', function (): void {
    $this->seed(AnnouncementSeeder::class);
    $this->actingAs(createUser());

    $announcements = Announcement::query()->where('button_url', 'like', '/%')->get();

    expect($announcements)->not->toBeEmpty();

    foreach ($announcements as $announcement) {
        expect($this->get((string) $announcement->button_url)->status())->not->toBe(404);
    }
});

it('credits the seeded announcements to an administrator', function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->whereNot('created_by', $user->id)->exists())->toBeFalse();
});

it('seeds announcements without author when no administrator exists', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->whereNotNull('created_by')->exists())->toBeFalse();
});

it('records nothing in the activity log', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(ActivityLog::query()->count())->toBe(0);
});

it('does nothing when announcements already exist', function (): void {
    $this->seed(AnnouncementSeeder::class);
    $announcementCount = Announcement::query()->count();
    $reviewCount = AnnouncementReview::query()->count();

    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->count())->toBe($announcementCount)
        ->and(AnnouncementReview::query()->count())->toBe($reviewCount);
});

it('shows an English-speaking user the translated announcements and the untranslated toast in Spanish', function (): void {
    $this->seed(AnnouncementSeeder::class);
    app()->setLocale(PreferredLocale::ENGLISH->value);

    $shownAnnouncements = Announcement::shownTo(createUser())->keyBy(spanishTitleOf(...));
    $announcement = Announcement::shownTo(null)->sole();

    expect($announcement->title)->toBe('Connect with your friends on social-hub')
        ->and($announcement->displayedLocale())->toBe('en')
        ->and($shownAnnouncements->get(AnnouncementSeeder::NEWS_CARD_TITLE)?->title)->toBe('Posts with several images are coming')
        ->and($shownAnnouncements->get(AnnouncementSeeder::TWO_FACTOR_TITLE)?->title)->toBe('Turn on two-step verification')
        ->and($shownAnnouncements->get(AnnouncementSeeder::TWO_FACTOR_TITLE)?->button_label)->toBe('Turn on now')
        ->and($shownAnnouncements->get(AnnouncementSeeder::APPROVED_WORKFLOW_TITLE)?->title)->toBe(AnnouncementSeeder::APPROVED_WORKFLOW_TITLE)
        ->and($shownAnnouncements->get(AnnouncementSeeder::APPROVED_WORKFLOW_TITLE)?->displayedLocale())->toBe('es');
});

it('writes every seeded announcement in Spanish', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(Announcement::query()->where('source_locale', '!=', PreferredLocale::SPANISH->value)->exists())->toBeFalse();
});

it('seeds clicks on every started announcement with a button and a dismissal with each click where the button closes it', function (): void {
    seedAnnouncementsWithReaders($this);

    $announcementsWithoutClicks = Announcement::query()
        ->whereDoesntHave('clickedBy')
        ->get()
        ->filter(fn (Announcement $announcement): bool => canBeReactedTo($announcement) && $announcement->hasButton());

    $dismissedAt = AnnouncementDismissal::query()->get()->mapWithKeys(
        fn (AnnouncementDismissal $announcementDismissal): array => [
            $announcementDismissal->announcement_id.'-'.$announcementDismissal->user_id => $announcementDismissal->created_at?->toDateTimeString(),
        ],
    );
    $clicksWithoutDismissal = AnnouncementClick::query()
        ->with('announcement')
        ->get()
        ->filter(fn (AnnouncementClick $announcementClick): bool => \in_array($announcementClick->announcement->display, [AnnouncementDisplay::Card, AnnouncementDisplay::Feed, AnnouncementDisplay::Dialog], true)
            && $dismissedAt->get($announcementClick->announcement_id.'-'.$announcementClick->user_id) !== $announcementClick->created_at?->toDateTimeString());

    expect(AnnouncementClick::query()->count())->toBeGreaterThan(0)
        ->and(AnnouncementDismissal::query()->count())->toBeGreaterThan(AnnouncementClick::query()->count())
        ->and($announcementsWithoutClicks)->toBeEmpty()
        ->and($clicksWithoutDismissal)->toBeEmpty();
});

it('seeds no click or dismissal on announcements users cannot react to or outside their life', function (): void {
    seedAnnouncementsWithReaders($this);

    $clickedAnnouncements = Announcement::query()->whereHas('clickedBy')->get()
        ->reject(fn (Announcement $announcement): bool => canBeReactedTo($announcement) && $announcement->hasButton());
    $dismissedAnnouncements = Announcement::query()->whereHas('dismissedBy')->get()
        ->reject(canBeReactedTo(...));

    expect($clickedAnnouncements)->toBeEmpty()
        ->and($dismissedAnnouncements)->toBeEmpty();

    $reactions = [
        ...AnnouncementClick::query()->with('announcement')->get()->all(),
        ...AnnouncementDismissal::query()->with('announcement')->get()->all(),
    ];
    $reactionsOutsideLife = array_filter(
        $reactions,
        fn (AnnouncementClick|AnnouncementDismissal $reaction): bool => $reaction->created_at?->between(
            $reaction->announcement->starts_at,
            $reaction->announcement->ends_at?->min(now()) ?? now(),
        ) !== true,
    );

    expect($reactions)->not->toBeEmpty()
        ->and($reactionsOutsideLife)->toBeEmpty();
});

it('seeds no click or dismissal for administrators or for users outside the audience', function (): void {
    ['administrator' => $administrator, 'usersWithTwoFactor' => $usersWithTwoFactor] = seedAnnouncementsWithReaders($this);
    $withoutTwoFactorIds = Announcement::query()->where('audience', AnnouncementAudience::WithoutTwoFactor->value)->pluck('id')->all();
    $twoFactorUserIds = array_map(fn (User $user): int => $user->id, $usersWithTwoFactor);

    foreach ([AnnouncementClick::query(), AnnouncementDismissal::query()] as $builder) {
        expect($builder->clone()->where('user_id', $administrator->id)->exists())->toBeFalse()
            ->and($builder->clone()->whereIn('user_id', $twoFactorUserIds)->whereIn('announcement_id', $withoutTwoFactorIds)->exists())->toBeFalse();
    }

    expect(AnnouncementDismissal::query()->whereIn('user_id', $twoFactorUserIds)->exists())->toBeTrue();
});

it('seeds no click or dismissal when there are no users', function (): void {
    $this->seed(AnnouncementSeeder::class);

    expect(AnnouncementClick::query()->count())->toBe(0)
        ->and(AnnouncementDismissal::query()->count())->toBe(0);
});
