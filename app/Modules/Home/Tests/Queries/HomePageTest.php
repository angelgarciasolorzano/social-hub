<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the home feed and page translations for a verified user', function (): void {
    $user = createUser();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('home/Home')
            ->has('posts.data', 0)
            ->missing('comments')
            ->missing('replies')
            ->where(
                'translations.home/feed.states.end',
                translatedTextIn($user->preferred_locale, 'home/feed.states.end'),
            )
            ->where(
                'translations.notification/center.page.title',
                translatedTextIn($user->preferred_locale, 'notification/center.page.title'),
            )
        );
});

it('redirects guests to the login page', function (): void {
    $this->get(route('home'))
        ->assertRedirect(route('login'));
});

it('keeps authentication and email verification middleware on the home route', function (): void {
    $homeRoute = Route::getRoutes()->getByName('home');

    if ($homeRoute === null) {
        $this->fail('The home route should be registered.');

        return;
    }

    expect($homeRoute->gatherMiddleware())->toContain('auth')->toContain('verified');
});
