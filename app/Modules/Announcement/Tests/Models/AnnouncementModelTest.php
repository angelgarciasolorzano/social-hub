<?php

declare(strict_types=1);

use App\Modules\Announcement\Database\Factories\AnnouncementClickFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementDismissalFactory;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;

it('reads a new announcement status as draft', function (): void {
    $attributes = AnnouncementTestData::factory()->makeOne()->only([
        'title',
        'body',
        'type',
        'audience',
        'starts_at',
        'ends_at',
    ]);
    $announcement = Announcement::query()->create($attributes)->refresh();

    expect($announcement->status)->toBe(AnnouncementStatus::Draft);
});

it('casts each persisted review action to its enum', function (AnnouncementReviewAction $announcementReviewAction): void {
    $announcementReview = AnnouncementTestData::reviewFactory()->createOne(['action' => $announcementReviewAction])->refresh();

    expect($announcementReview->action)->toBe($announcementReviewAction)
        ->and($announcementReview->created_at)->toBeInstanceOf(CarbonImmutable::class);
})->with(AnnouncementReviewAction::cases());

it('returns the announcement and user associated with a review', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();
    $user = createUser();
    $announcementReview = AnnouncementTestData::reviewFactory()
        ->for($announcement, 'announcement')
        ->createOne(['reviewed_by' => $user->id]);

    expect($announcementReview->announcement->is($announcement))->toBeTrue()
        ->and($announcementReview->reviewedBy?->is($user))->toBeTrue();
});

it('returns review history by creation time and then id', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();
    $announcementReview = AnnouncementTestData::reviewFactory()->for($announcement, 'announcement')->createOne([
        'created_at' => CarbonImmutable::parse('2026-10-03 12:00:00'),
    ]);
    $firstSameTimeReview = AnnouncementTestData::reviewFactory()->for($announcement, 'announcement')->createOne([
        'created_at' => CarbonImmutable::parse('2026-10-01 12:00:00'),
    ]);
    $secondSameTimeReview = AnnouncementTestData::reviewFactory()->for($announcement, 'announcement')->createOne([
        'created_at' => CarbonImmutable::parse('2026-10-01 12:00:00'),
    ]);

    expect($announcement->reviews()->pluck('id')->all())->toBe([
        $firstSameTimeReview->id,
        $secondSameTimeReview->id,
        $announcementReview->id,
    ]);
});

it('returns no review actor after that user is deleted', function (): void {
    $user = createUser();
    $announcementReview = AnnouncementTestData::reviewFactory()->createOne(['reviewed_by' => $user->id]);

    $user->delete();

    expect($announcementReview->refresh()->reviewedBy)->toBeNull();
});

it('creates a toast for everyone that is active now by default', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();

    expect($announcement->audience)->toBe(AnnouncementAudience::All)
        ->and($announcement->display)->toBe(AnnouncementDisplay::Toast)
        ->and($announcement->button_label)->toBeNull()
        ->and($announcement->starts_at->isPast())->toBeTrue()
        ->and($announcement->ends_at?->isFuture())->toBeTrue()
        ->and($announcement->creator)->not->toBeNull();
});

it('creates each state with coherent dates', function (AnnouncementFactory $announcementFactory, bool $hasStarted, bool $hasEnded): void {
    $announcement = $announcementFactory->createOne()->refresh();

    expect($announcement->starts_at->isPast())->toBe($hasStarted)
        ->and($announcement->ends_at?->isPast())->toBe($hasEnded)
        ->and($announcement->ends_at?->greaterThan($announcement->starts_at))->toBeTrue();
})->with([
    'scheduled' => [fn (): AnnouncementFactory => AnnouncementTestData::factory()->scheduled(), false, false],
    'active' => [fn (): AnnouncementFactory => AnnouncementTestData::factory()->active(), true, false],
    'expired' => [fn (): AnnouncementFactory => AnnouncementTestData::factory()->expired(), true, true],
]);

it('applies the button, audience, type and author states', function (): void {
    $user = createUser();

    $announcement = AnnouncementTestData::factory()
        ->withButton()
        ->forAudience(AnnouncementAudience::WithoutTwoFactor)
        ->ofType(AnnouncementType::Critical)
        ->createdBy($user)
        ->createOne()
        ->refresh();

    expect($announcement->button_label)->not->toBeNull()
        ->and($announcement->button_url)->toStartWith('https://')
        ->and($announcement->audience)->toBe(AnnouncementAudience::WithoutTwoFactor)
        ->and($announcement->type)->toBe(AnnouncementType::Critical)
        ->and($announcement->creator?->is($user))->toBeTrue();
});

it('shows an announcement as a dialog with the asDialog state', function (): void {
    expect(AnnouncementTestData::factory()->asDialog()->createOne()->refresh()->display)->toBe(AnnouncementDisplay::Dialog);
});

it('reads an announcement created without display as a toast', function (): void {
    $attributes = AnnouncementTestData::factory()->makeOne()->only(['title', 'body', 'type', 'audience', 'starts_at', 'ends_at']);

    expect(Announcement::query()->create($attributes)->refresh()->display)->toBe(AnnouncementDisplay::Toast);
});

it('reads an announcement created without category as a new feature', function (): void {
    $attributes = AnnouncementTestData::factory()->makeOne()->only(['title', 'body', 'type', 'audience', 'starts_at', 'ends_at']);

    expect(Announcement::query()->create($attributes)->refresh()->category)->toBe(AnnouncementCategory::Feature);
});

it('casts each persisted category to its enum', function (AnnouncementCategory $announcementCategory): void {
    expect(AnnouncementTestData::factory()->ofCategory($announcementCategory)->createOne()->refresh()->category)->toBe($announcementCategory);
})->with(AnnouncementCategory::cases());

it('rejects a category outside the enum', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();

    expect(fn (): bool => $announcement->forceFill(['category' => 'news'])->save())->toThrow(ValueError::class);
});

it('shows an announcement as a corner card with the asCard state', function (): void {
    expect(AnnouncementTestData::factory()->asCard()->createOne()->refresh()->display)->toBe(AnnouncementDisplay::Card);
});

it('shows an announcement as a guest banner for everyone with the asBanner state', function (): void {
    $announcement = AnnouncementTestData::factory()
        ->forAudience(AnnouncementAudience::Authenticated)
        ->asBanner()
        ->createOne()
        ->refresh();

    expect($announcement->display)->toBe(AnnouncementDisplay::Banner)
        ->and($announcement->audience)->toBe(AnnouncementAudience::All);
});

it('rejects a display outside the enum', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();

    expect(fn (): bool => $announcement->forceFill(['display' => 'popup'])->save())->toThrow(ValueError::class);
});

it('lists only the users who dismissed the announcement', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne();
    $otherAnnouncement = AnnouncementTestData::factory()->createOne();
    $dismissingUser = createUser();
    $otherUser = createUser();
    $announcement->dismissedBy()->attach($dismissingUser, ['created_at' => now()]);
    $otherAnnouncement->dismissedBy()->attach($otherUser, ['created_at' => now()]);

    expect($announcement->dismissedBy()->pluck('users.id')->all())->toBe([$dismissingUser->id]);
});

it('lists only the users who clicked the announcement button, with when they clicked', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();
    $otherAnnouncement = AnnouncementTestData::factory()->withButton()->createOne();
    $clickingUser = createUser();
    $otherUser = createUser();
    $clickedAt = CarbonImmutable::parse('2026-12-01 10:00:00');
    $announcement->clickedBy()->attach($clickingUser, ['created_at' => $clickedAt]);
    $otherAnnouncement->clickedBy()->attach($otherUser, ['created_at' => now()]);

    expect($announcement->clickedBy()->pluck('users.id')->all())->toBe([$clickingUser->id])
        ->and($announcement->clickedBy()->wherePivot('created_at', $clickedAt)->pluck('users.id')->all())->toBe([$clickingUser->id]);
});

it('reads each click and dismissal through its own pivot model, with its date', function (): void {
    $user = createUser();
    $clickedAt = CarbonImmutable::parse('2026-12-01 10:00:00');
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();
    $announcement->clickedBy()->attach($user, ['created_at' => $clickedAt]);
    $announcement->dismissedBy()->attach($user, ['created_at' => $clickedAt]);

    $announcementClick = AnnouncementClick::query()->sole();
    $announcementDismissal = AnnouncementDismissal::query()->sole();

    expect($announcement->clickedBy()->sole()->getRelation('pivot'))->toBeInstanceOf(AnnouncementClick::class)
        ->and($announcement->dismissedBy()->sole()->getRelation('pivot'))->toBeInstanceOf(AnnouncementDismissal::class)
        ->and($announcementClick->created_at?->equalTo($clickedAt))->toBeTrue()
        ->and($announcementClick->announcement->is($announcement))->toBeTrue()
        ->and($announcementClick->user->is($user))->toBeTrue()
        ->and($announcementDismissal->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($announcementDismissal->user->is($user))->toBeTrue();
});

it('creates a click on an announcement with a button and a dismissal with their factories', function (): void {
    /** @var AnnouncementClickFactory $announcementClickFactory */
    $announcementClickFactory = AnnouncementClick::factory();
    /** @var AnnouncementDismissalFactory $announcementDismissalFactory */
    $announcementDismissalFactory = AnnouncementDismissal::factory();

    $announcementClick = $announcementClickFactory->createOne();
    $announcementDismissal = $announcementDismissalFactory->createOne();

    expect($announcementClick->announcement->hasButton())->toBeTrue()
        ->and($announcementClick->announcement->clickedBy()->pluck('users.id')->all())->toBe([$announcementClick->user_id])
        ->and($announcementDismissal->announcement->dismissedBy()->pluck('users.id')->all())->toBe([$announcementDismissal->user_id]);
});

it('lists nobody for an announcement without clicks', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    expect($announcement->clickedBy)->toBeEmpty();
});

it('records each user once as a click or a dismissal within the life of the announcement', function (): void {
    $firstUser = createUser();
    $secondUser = createUser();

    $announcement = AnnouncementTestData::factory()->withButton()->expired()
        ->clickedBy([$firstUser, $secondUser, $firstUser])
        ->dismissedBy([$firstUser])
        ->createOne();
    $lifetime = [$announcement->starts_at, $announcement->ends_at];

    expect($announcement->clickedBy()->count())->toBe(2)
        ->and($announcement->clickedBy()->wherePivotBetween('created_at', $lifetime)->pluck('users.id')->sort()->values()->all())
        ->toBe([$firstUser->id, $secondUser->id])
        ->and($announcement->dismissedBy()->count())->toBe(1)
        ->and($announcement->dismissedBy()->wherePivotBetween('created_at', $lifetime)->pluck('users.id')->all())
        ->toBe([$firstUser->id]);
});

it('records no click or dismissal when no user is given', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->clickedBy([])->dismissedBy([])->createOne();

    expect($announcement->clickedBy)->toBeEmpty()
        ->and($announcement->dismissedBy)->toBeEmpty();
});

it('returns no creator once the author is deleted', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->createdBy($user)->createOne();

    $user->delete();

    expect($announcement->refresh()->creator)->toBeNull()
        ->and($announcement->created_by)->toBeNull();
});

it('reads the translation of the application language and falls back to the language it was written in', function (): void {
    app()->setLocale(PreferredLocale::ENGLISH->value);
    $translatedAnnouncement = AnnouncementTestData::factory()
        ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Scheduled maintenance', 'body' => '<p>Tonight.</p>'])
        ->createOne(['title' => ['es' => 'Mantenimiento programado']])
        ->refresh();
    $untranslatedAnnouncement = AnnouncementTestData::factory()->createOne(['title' => ['es' => 'Solo en español']])->refresh();

    expect($translatedAnnouncement->title)->toBe('Scheduled maintenance')
        ->and($translatedAnnouncement->safeBodyHtml())->toContain('Tonight.')
        ->and($translatedAnnouncement->displayedLocale())->toBe('en')
        ->and($translatedAnnouncement->missingLocales())
        ->toBeEmpty()
        ->and($untranslatedAnnouncement->title)->toBe('Solo en español')
        ->and($untranslatedAnnouncement->displayedLocale())->toBe('es')
        ->and($untranslatedAnnouncement->missingLocales())->toBe([PreferredLocale::ENGLISH]);
});

it('shows the original text for a language the application does not have', function (): void {
    $announcement = AnnouncementTestData::factory()->createOne(['title' => ['es' => 'Hola']])->refresh();

    app()->setLocale('fr');

    expect($announcement->title)->toBe('Hola')
        ->and($announcement->displayedLocale())->toBe('es');
});

it('stores a single text in the language the announcement was written in and keeps a missing button label null', function (): void {
    app()->setLocale(PreferredLocale::SPANISH->value);
    $announcement = AnnouncementTestData::factory()->sourceLocale(PreferredLocale::ENGLISH)->createOne()->refresh();

    $announcement->update(['title' => 'Release notes', 'button_label' => null]);
    $announcement->refresh();

    expect($announcement->source_locale)->toBe(PreferredLocale::ENGLISH)
        ->and($announcement->getTranslations('title'))->toBe(['en' => 'Release notes'])
        ->and($announcement->title)->toBe('Release notes')
        ->and($announcement->button_label)->toBeNull()
        ->and($announcement->getTranslatedLocales('body'))->toBe(['en']);
});

it('replaces every stored translation with the ones it receives', function (): void {
    $announcement = AnnouncementTestData::factory()
        ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Maintenance', 'body' => '<p>Tonight.</p>'])
        ->createOne(['title' => ['es' => 'Mantenimiento']]);

    $announcement->update(['title' => ['es' => 'Mantenimiento nocturno']]);

    expect($announcement->refresh()->getTranslations('title'))->toBe(['es' => 'Mantenimiento nocturno']);
});

it('limits the in review scope to the announcements waiting for review', function (): void {
    $announcementsByStatus = [];

    foreach (AnnouncementStatus::cases() as $announcementStatus) {
        $announcementsByStatus[$announcementStatus->value] = AnnouncementTestData::factory()->withStatus($announcementStatus)->createOne();
    }

    expect(Announcement::query()->inReview()->pluck('id')->all())
        ->toBe([$announcementsByStatus[AnnouncementStatus::InReview->value]->id])
        ->and(Announcement::query()->approved()->pluck('id')->all())
        ->toBe([$announcementsByStatus[AnnouncementStatus::Approved->value]->id]);
});
