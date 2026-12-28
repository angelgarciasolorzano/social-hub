<?php

declare(strict_types=1);

use App\Modules\Post\Props\RefreshedPostProps;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\DB;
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

    throw_if($homeRoute === null, RuntimeException::class, 'The home route should be registered.');

    expect($homeRoute->gatherMiddleware())->toContain('auth')->toContain('verified');
});

it('shares the texts of the post card and of the comments in the language of the person', function (PreferredLocale $preferredLocale): void {
    $this->actingAs(createUserPreferring($preferredLocale))
        ->get(route('home'))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('translations.post/card.content.show_more', translatedTextIn($preferredLocale, 'post/card.content.show_more'))
            ->where('translations.comment/thread.list.title', translatedTextIn($preferredLocale, 'comment/thread.list.title')));
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('leaves the refreshed post out of a normal visit', function (): void {
    $user = createUser();
    $post = createPost($user);

    $this->actingAs($user)
        ->get(route('home', [RefreshedPostProps::POST_PARAMETER => $post->id]))
        ->assertInertia(fn (Assert $assert): Assert => $assert->has('posts.data', 1)->missing('refreshedPost'));
});

it('refreshes one post without reading the feed again', function (): void {
    $user = createUser();
    $post = createPost($user);
    createPost($user);
    createCommentOn($post);

    $this->actingAs($user);
    $headers = inertiaPartialHeaders($this, 'home/Home', 'refreshedPost');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(route('home', [RefreshedPostProps::POST_PARAMETER => $post->id]), $headers)
        ->assertOk()
        ->assertJsonPath('props.refreshedPost.id', $post->id)
        ->assertJsonPath('props.refreshedPost.commentsCount', 1)
        ->assertJsonMissingPath('props.posts');

    $postQueries = array_filter(
        array_column(DB::connection()->getQueryLog(), 'query'),
        static fn (string $query): bool => str_contains($query, 'from `posts`'),
    );
    DB::disableQueryLog();

    expect($postQueries)->toHaveCount(1);
});
