<?php

declare(strict_types=1);

use App\Modules\Announcement\Enums\AnnouncementCategory;
use App\Modules\Announcement\Enums\AnnouncementType;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

/**
 * An English text of the announcements the frontend shows.
 *
 * @param  array<string, int|string>  $replacements
 */
function announcementText(string $key, array $replacements = []): string
{
    return strtr(
        translatedTextIn(PreferredLocale::ENGLISH, 'announcement/system.'.$key),
        array_combine(
            array_map(static fn (string $placeholder): string => ':'.$placeholder, array_keys($replacements)),
            array_map(strval(...), array_values($replacements)),
        ),
    );
}

it('shows a guest the banner above the landing header, keeps it closed and never shows it elsewhere', function (): void {
    $announcement = AnnouncementTestData::factory()->asBanner()->createOne(['title' => 'A banner for guests']);
    AnnouncementTestData::factory()->createOne(['title' => 'A notice for users']);

    visit('/login')
        ->assertDontSee('A banner for guests')
        ->assertDontSee('A notice for users')
        ->assertNoJavaScriptErrors();

    $webpage = visit('/')
        ->assertSee('A banner for guests')
        ->assertDontSee('A notice for users')
        ->click('[aria-label="'.announcementText('close_named', ['title' => $announcement->title]).'"]')
        ->assertDontSee('A banner for guests');

    $webpage->refresh()
        ->assertDontSee('A banner for guests')
        ->assertNoJavaScriptErrors();
});

it('shows a signed-in user the notice stack, closes every notice and keeps them closed after navigating', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    AnnouncementTestData::factory()->ofType(AnnouncementType::Warning)->createOne(['title' => 'First notice', 'starts_at' => now()->subDay()]);
    AnnouncementTestData::factory()->ofType(AnnouncementType::Info)->createOne(['title' => 'Second notice', 'starts_at' => now()->subDays(2)]);
    AnnouncementTestData::factory()->ofType(AnnouncementType::Info)->createOne(['title' => 'Third notice', 'starts_at' => now()->subDays(3)]);
    AnnouncementTestData::factory()->asBanner()->createOne(['title' => 'A banner for guests']);

    $testCase->actingAs(createUser());

    $webpage = visit(route('friendships.index', absolute: false))
        ->assertSee(announcementText('counter', ['current' => 1, 'total' => 3]))
        ->assertSee('First notice')
        ->assertDontSee('A banner for guests')
        ->click('[aria-label="'.announcementText('next').'"]')
        ->assertSee(announcementText('counter', ['current' => 2, 'total' => 3]))
        ->assertSee('Second notice')
        ->click('[aria-label="'.announcementText('close_named', ['title' => 'Second notice']).'"]')
        ->assertDontSee('Second notice')
        ->click('button:has-text("'.announcementText('close_all').'")')
        ->assertDontSee('First notice')
        ->assertDontSee('Third notice');

    $webpage->navigate(route('home', absolute: false))
        ->assertDontSee('First notice')
        ->assertDontSee('Second notice')
        ->assertDontSee('Third notice')
        ->assertNoJavaScriptErrors();

    expect(Announcement::query()->whereHas('dismissedBy')->count())->toBe(3);
});

it('shows one dialog over everything else and never brings it back once closed', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $announcement = AnnouncementTestData::factory()->asDialog()->ofType(AnnouncementType::Critical)->createOne(['title' => 'An important dialog']);
    AnnouncementTestData::factory()->createOne(['title' => 'A notice behind the dialog']);

    $testCase->actingAs(createUser());

    $webpage = visit(route('friendships.index', absolute: false))
        ->assertSee('An important dialog')
        ->assertDontSee('A notice behind the dialog')
        ->click('[role=dialog] [aria-label="'.announcementText('close_named', ['title' => $announcement->title]).'"]')
        ->assertDontSee('An important dialog')
        ->assertSee('A notice behind the dialog');

    $webpage->refresh()
        ->assertDontSee('An important dialog')
        ->assertSee('A notice behind the dialog')
        ->assertNoJavaScriptErrors();
});

it('shows the feed card only at the top of the home feed', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = createUser();
    $friend = createUser();
    createFriendship($user, $friend);
    createPost($friend, ['content' => 'A post from a friend']);
    $announcement = AnnouncementTestData::factory()->asFeedCard()->ofCategory(AnnouncementCategory::Feature)->createOne(['title' => 'A feed card']);

    $testCase->actingAs($user);

    visit(route('friendships.index', absolute: false))
        ->assertDontSee('A feed card');

    $webpage = visit(route('home', absolute: false))
        ->assertSee(announcementText('feed_title'))
        ->assertSee('A feed card')
        ->assertSee('A post from a friend')
        ->click('[aria-label="'.announcementText('close_named', ['title' => $announcement->title]).'"]')
        ->assertDontSee('A feed card')
        ->assertSee('A post from a friend');

    $webpage->navigate(route('home', absolute: false))
        ->assertDontSee('A feed card')
        ->assertNoJavaScriptErrors();
});

it('shows the corner card on every page, the home page included', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    AnnouncementTestData::factory()->asCard()->ofCategory(AnnouncementCategory::Community)->createOne(['title' => 'A corner card']);

    $testCase->actingAs(createUser());

    visit(route('friendships.index', absolute: false))
        ->assertSee('A corner card')
        ->assertSee(announcementText('not_now'));

    visit(route('home', absolute: false))
        ->assertSee('A corner card')
        ->assertDontSee(announcementText('feed_title'))
        ->assertNoJavaScriptErrors();
});

it('records the click of a signed-in user who follows the button of the corner card, which also closes it', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = createUser();
    $announcement = AnnouncementTestData::factory()->asCard()->createOne([
        'title' => 'A corner card',
        'button_label' => 'See your friends',
        'button_url' => route('friendships.index', absolute: false),
    ]);

    $testCase->actingAs($user);

    visit(route('home', absolute: false))
        ->assertSee('A corner card')
        ->click('a:has-text("See your friends")')
        ->assertPathIs(route('friendships.index', absolute: false))
        ->assertDontSee('A corner card')
        ->assertNoJavaScriptErrors();

    expect($announcement->clickedBy()->pluck('users.id')->all())->toBe([$user->id])
        ->and($announcement->dismissedBy()->pluck('users.id')->all())->toBe([$user->id]);
});

it('records no click when a guest follows the button of the banner', function (): void {
    AnnouncementTestData::factory()->asBanner()->createOne([
        'title' => 'A banner for guests',
        'button_label' => 'Create your account',
        'button_url' => route('register', absolute: false),
    ]);

    visit('/')
        ->click('a:has-text("Create your account")')
        ->assertPathIs(route('register', absolute: false))
        ->assertNoJavaScriptErrors();

    expect(AnnouncementClick::query()->count())->toBe(0);
});

it("does not carry one account's closes over to the next one signed in on the same tab", function (): void {
    $announcement = AnnouncementTestData::factory()->asCard()->createOne(['title' => 'A corner card']);
    $firstUser = createUser();
    $secondUser = createUser();

    visit(route('login', absolute: false))
        ->fill('email', $firstUser->email)
        ->fill('password', 'password')
        ->click('button[data-test="login-button"]')
        ->assertPathIs('/home')
        ->assertSee('A corner card')
        ->click('[aria-label="'.announcementText('close_named', ['title' => $announcement->title]).'"]')
        ->assertDontSee('A corner card')
        ->click('[data-slot="dropdown-menu-trigger"]')
        ->click('Cerrar Sesión')
        ->assertPathIs('/')
        ->click('Login')
        ->assertPathIs('/login')
        ->fill('email', $secondUser->email)
        ->fill('password', 'password')
        ->click('button[data-test="login-button"]')
        ->assertPathIs('/home')
        ->assertSee('A corner card')
        ->assertNoJavaScriptErrors();
});

it('shows an English-speaking user the translation, or the original text marked with its language', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    AnnouncementTestData::factory()
        ->asCard()
        ->withTranslation(PreferredLocale::ENGLISH, ['title' => 'Posts with several images', 'body' => '<p>Coming soon.</p>'])
        ->createOne(['title' => 'Publicaciones con varias imágenes']);
    AnnouncementTestData::factory()->createOne([
        'title' => 'Aviso solo en español',
        'body' => '<p>Este aviso no tiene traducción.</p>',
    ]);

    $testCase->actingAs(createUserPreferring(PreferredLocale::ENGLISH));

    visit(route('friendships.index', absolute: false))
        ->assertSee('Posts with several images')
        ->assertDontSee('Publicaciones con varias imágenes')
        ->assertSee('Aviso solo en español')
        ->assertSee('Este aviso no tiene traducción.')
        ->assertPresent('[lang="en"]:has-text("Posts with several images")')
        ->assertPresent('[lang="es"]:has-text("Aviso solo en español")')
        ->assertNoJavaScriptErrors();
});
