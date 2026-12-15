<?php

declare(strict_types=1);

use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Count the queries that read announcements or their media while rendering the home page.
 */
function countAnnouncementQueriesOnHome(TestCase $testCase): int
{
    $databaseConnection = DB::connection();
    $databaseConnection->flushQueryLog();
    $databaseConnection->enableQueryLog();

    $testCase->get(route('home'))->assertOk();

    $announcementQueries = array_filter(
        $databaseConnection->getQueryLog(),
        fn (array $query): bool => str_contains($query['query'], 'announcement')
            || str_contains($query['query'], '`media`'),
    );
    $databaseConnection->disableQueryLog();

    return count($announcementQueries);
}

it('shares only the running banner with a guest on the login page', function (): void {
    $announcement = AnnouncementTestData::factory()->asBanner()->createOne();
    AnnouncementTestData::factory()->forAudience(AnnouncementAudience::All)->createOne();
    AnnouncementTestData::factory()->forAudience(AnnouncementAudience::Authenticated)->createOne();
    AnnouncementTestData::factory()->asBanner()->expired()->createOne();

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->has('announcements', 1)
            ->where('announcements.0.id', $announcement->id)
            ->has('announcements.0', fn (Assert $assert): Assert => $assert
                ->hasAll(['id', 'locale', 'title', 'bodyHtml', 'type', 'category', 'display', 'buttonLabel', 'buttonUrl', 'imageUrl'])
                ->missing('isDismissible')
            )
        );
});

it('shares only approved announcements with guests and signed-in users', function (AnnouncementStatus $announcementStatus): void {
    $banner = AnnouncementTestData::factory()->asBanner()->withStatus(AnnouncementStatus::Approved)->createOne();
    AnnouncementTestData::factory()->asBanner()->withStatus($announcementStatus)->createOne();
    $announcement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::Approved)->createOne();
    AnnouncementTestData::factory()->withStatus($announcementStatus)->createOne();

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->has('announcements', 1)
            ->where('announcements.0.id', $banner->id)
        );

    $this->actingAs(createUser())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->has('announcements', 1)
            ->where('announcements.0.id', $announcement->id)
        );
})->with([
    'draft' => AnnouncementStatus::Draft,
    'in review' => AnnouncementStatus::InReview,
    'rejected' => AnnouncementStatus::Rejected,
]);

it('shares the announcements for users without two-factor with a signed-in user who lacks it', function (): void {
    $announcement = AnnouncementTestData::factory()
        ->ofType(AnnouncementType::Info)
        ->forAudience(AnnouncementAudience::All)
        ->createOne(['starts_at' => now()->subDay()]);
    $forWithoutTwoFactor = AnnouncementTestData::factory()
        ->ofType(AnnouncementType::Info)
        ->forAudience(AnnouncementAudience::WithoutTwoFactor)
        ->createOne(['starts_at' => now()->subHour()]);

    $this->actingAs(createUser())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->has('announcements', 2)
            ->where('announcements.0.id', $forWithoutTwoFactor->id)
            ->where('announcements.1.id', $announcement->id)
        );
});

it('shares at most one dialog, three toasts and one card with a signed-in user', function (): void {
    AnnouncementTestData::factory()->count(2)->asDialog()->create();
    AnnouncementTestData::factory()->count(5)->create();
    AnnouncementTestData::factory()->count(2)->asCard()->create();
    AnnouncementTestData::factory()->asBanner()->createOne();

    $this->actingAs(createUser())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->has('announcements', 5)
            ->where(
                'announcements',
                fn (Collection $announcements): bool => $announcements->countBy('display')->sortKeys()->all() === ['card' => 1, 'dialog' => 1, 'toast' => 3],
            )
        );
});

it('shares at most one banner with a guest', function (): void {
    AnnouncementTestData::factory()->count(2)->asBanner()->create();

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->has('announcements', 1)->where('announcements.0.display', 'banner'));
});

it('does not share an announcement the user dismissed', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->createOne();
    $announcement->dismissedBy()->attach($user, ['created_at' => now()]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn (Assert $assert): Assert => $assert->has('announcements', 0));
});

it('reads the announcements with a fixed number of queries however many there are', function (): void {
    Storage::fake('public');
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->actingAs(createUser());

    $announcement = AnnouncementTestData::factory()->createOne();
    $announcement->addMedia(UploadedFile::fake()->image('banner.jpg'))
        ->toMediaCollection(Announcement::IMAGE_MEDIA_COLLECTION);

    countAnnouncementQueriesOnHome($testCase);
    $queriesWithOneAnnouncement = countAnnouncementQueriesOnHome($testCase);

    foreach (range(1, 2) as $index) {
        AnnouncementTestData::factory()->createOne()->addMedia(UploadedFile::fake()->image('banner.jpg'))
            ->toMediaCollection(Announcement::IMAGE_MEDIA_COLLECTION);
    }

    expect($queriesWithOneAnnouncement)->toBeGreaterThan(0)
        ->and(countAnnouncementQueriesOnHome($testCase))->toBe($queriesWithOneAnnouncement);
});

it('shares the announcements in the language the user prefers', function (): void {
    AnnouncementTestData::factory()
        ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Scheduled maintenance', 'body' => '<p>Tonight</p>'])
        ->createOne(['title' => 'Mantenimiento programado']);

    $this->actingAs(createUserPreferring(PreferredLocale::ENGLISH))
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('announcements.0.locale', 'en')
            ->where('announcements.0.title', 'Scheduled maintenance')
            ->where('announcements.0.bodyHtml', '<p>Tonight</p>')
        );
});
