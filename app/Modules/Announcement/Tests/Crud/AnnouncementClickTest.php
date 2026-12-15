<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Models\ActivityLog;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Record a click on the given announcement's button as the given user.
 *
 * @return TestResponse<Response>
 */
function clickAnnouncementAs(TestCase $testCase, User $user, Announcement $announcement): TestResponse
{
    return $testCase->actingAs($user)->postJson(route('announcements.click', $announcement));
}

/**
 * How many users clicked the given announcement's button.
 */
function announcementClickCount(Announcement $announcement): int
{
    return $announcement->clickedBy()->count();
}

it('records the click of a signed-in user on the button of an announcement they see', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    clickAnnouncementAs($this, $user, $announcement)
        ->assertOk()
        ->assertExactJson(['clicked' => true]);

    expect($announcement->clickedBy()->pluck('users.id')->all())->toBe([$user->id]);
});

it('keeps a single click when the request is repeated', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    clickAnnouncementAs($this, $user, $announcement)->assertOk();
    clickAnnouncementAs($this, $user, $announcement)->assertOk();

    expect(announcementClickCount($announcement))->toBe(1);
});

it('records the click of a user who already closed the announcement', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->asCard()->createOne();
    $announcement->dismissedBy()->attach($user, ['created_at' => now()]);

    clickAnnouncementAs($this, $user, $announcement)->assertOk();

    expect(announcementClickCount($announcement))->toBe(1);
});

it('records nothing in the activity log', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    clickAnnouncementAs($this, createUser(), $announcement)->assertOk();

    expect(ActivityLog::query()->count())->toBe(0);
});

it('rejects a guest without recording anything', function (): void {
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    $this->postJson(route('announcements.click', $announcement))->assertUnauthorized();

    expect(announcementClickCount($announcement))->toBe(0);
});

it('forbids clicking an announcement the user cannot click', function (AnnouncementFactory $announcementFactory): void {
    $announcement = $announcementFactory->createOne();

    clickAnnouncementAs($this, createUserWithTwoFactor(), $announcement)->assertForbidden();

    expect(announcementClickCount($announcement))->toBe(0);
})->with([
    'card without a button' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->asCard(),
    'guest banner' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->asBanner(),
    'expired' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->expired(),
    'scheduled' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->scheduled(),
    'for another audience' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->forAudience(AnnouncementAudience::WithoutTwoFactor),
    'draft' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->withStatus(AnnouncementStatus::Draft),
    'in review' => fn (): AnnouncementFactory => AnnouncementTestData::factory()->withButton()->withStatus(AnnouncementStatus::InReview),
]);

it('answers 404 for an announcement that does not exist', function (): void {
    $this->actingAs(createUser())
        ->postJson(route('announcements.click', ['announcement' => 999999]))
        ->assertNotFound();
});

it('allows 20 clicks per minute and then answers 429 with Retry-After', function (): void {
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->withButton()->createOne();

    foreach (range(1, 20) as $attempt) {
        clickAnnouncementAs($this, $user, $announcement)->assertOk();
    }

    clickAnnouncementAs($this, $user, $announcement)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});
