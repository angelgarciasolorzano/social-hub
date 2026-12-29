<?php

declare(strict_types=1);

use App\Modules\Friendship\Models\Friendship;
use App\Modules\User\Enums\PreferredLocale;
use Tests\TestCase;

it('shows the posts once the request is accepted and hides them again when the friend is removed', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $viewer = createUser();
    $profileUser = createUser();
    createFriendRequest($profileUser, $viewer);

    foreach (range(1, 12) as $position) {
        createPost($profileUser, ['content' => sprintf('Hidden post %02d', $position)]);
    }

    $testCase->actingAs($viewer);

    $hiddenTitle = translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.title');
    $removeLabel = translatedTextIn(PreferredLocale::ENGLISH, 'friendship/button.menu.remove_friend');

    $webpage = visit(route('profile.show', $profileUser, absolute: false))
        ->assertSee($hiddenTitle)
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.request_received'))
        ->assertScript('document.documentElement.innerHTML.includes("Hidden post")', false)
        ->click('[scroll-region] button:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'friendship/button.states.accept').'")')
        ->assertSee('Hidden post 12')
        ->assertDontSee($hiddenTitle);

    // Inertia puts the scroll position back right after a reload, so one jump may be undone before it loads the next page.
    for ($attempt = 0; $attempt < 20 && $webpage->script('document.body.textContent.includes("Hidden post 01")') !== true; $attempt++) {
        $webpage->script('document.querySelector("[scroll-region]").scrollTo(0, 100000)');
        $webpage->wait(0.1);
    }

    $webpage->assertSee('Hidden post 01')
        ->click('[scroll-region] button[aria-haspopup="menu"]:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'friendship/button.states.friends').'")')
        ->click('[role=menuitem]:has-text("'.$removeLabel.'")')
        ->click('[role=dialog] button:has-text("'.$removeLabel.'"), [role=alertdialog] button:has-text("'.$removeLabel.'")')
        ->assertSee($hiddenTitle)
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.no_relationship'))
        ->assertDontSee('Hidden post')
        ->assertScript('JSON.stringify(window.history.state.page.props.posts).includes("Hidden post")', false)
        ->assertNoJavaScriptErrors();

    expect(Friendship::query()->count())->toBe(0);
});

it('changes the description when a request is sent and cancelled', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $profileUser = createUser();
    $testCase->actingAs(createUser());

    visit(route('profile.show', $profileUser, absolute: false))
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.no_relationship'))
        ->click('[scroll-region] button:has-text("'.translatedTextIn(PreferredLocale::ENGLISH, 'friendship/button.states.add').'")')
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.request_sent'))
        ->click('[scroll-region] button[aria-haspopup="menu"]')
        ->click('[role=menuitem]')
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.no_relationship'))
        ->assertNoJavaScriptErrors();
});

it('shows a neutral description for a suspended friend and no notice on the own profile', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $viewer = createUser();
    $suspendedFriend = authorRelatedTo($viewer, 'suspended friend');
    createPost($viewer, ['content' => 'My own post']);

    $testCase->actingAs($viewer);

    visit(route('profile.show', $suspendedFriend, absolute: false))
        ->assertSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.unavailable'))
        ->assertNoJavaScriptErrors();

    visit(route('profile.show', $viewer, absolute: false))
        ->assertSee('My own post')
        ->assertDontSee(translatedTextIn(PreferredLocale::ENGLISH, 'profile/page.hidden.title'))
        ->assertNoJavaScriptErrors();
});
