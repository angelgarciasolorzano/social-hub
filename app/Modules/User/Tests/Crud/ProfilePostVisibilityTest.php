<?php

declare(strict_types=1);

use App\Modules\Post\Props\RefreshedPostProps;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the posts on the own profile', function (string $routeName): void {
    $user = createUser();
    $post = createPost($user);

    $this->actingAs($user)
        ->get($routeName === 'profile.index' ? route('profile.index') : route('profile.show', $user))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('canSeePosts', true)
            ->has('posts.data', 1)
            ->where('posts.data.0.id', $post->id));
})->with(['profile.index', 'profile.show']);

it('shows the posts of a friend, and only theirs', function (): void {
    $viewer = createUser();
    $friend = authorRelatedTo($viewer, 'friend who sent the request');
    $post = createPost($friend);
    createPost($viewer);

    $this->actingAs($viewer)
        ->get(route('profile.show', $friend))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('canSeePosts', true)
            ->has('posts.data', 1)
            ->where('posts.data.0.id', $post->id));
});

it('hides the posts from whoever is not a friend but still shows the person', function (string $relation): void {
    $viewer = createUser();
    $profileUser = authorRelatedTo($viewer, $relation);
    createPost($profileUser, ['content' => 'Texto que no debe salir']);

    $this->actingAs($viewer)
        ->get(route('profile.show', $profileUser))
        ->assertOk()
        ->assertDontSee('Texto que no debe salir')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('profile/Profile', shouldExist: false)
            ->where('canSeePosts', false)
            ->has('posts.data', 0)
            ->where('user.id', $profileUser->id)
            ->where('user.name', $profileUser->name)
            ->hasAll(['user.profilePicture', 'user.coverImage', 'profileFriendship.friendsCount']));
})->with([
    'a stranger' => ['stranger'],
    'a sent request' => ['sent request'],
    'a received request' => ['received request'],
    'a removed friend' => ['removed friend'],
    'a suspended friend' => ['suspended friend'],
]);

it('does not deliver the hidden posts to a partial reload either', function (): void {
    $viewer = createUser();
    $post = createPost();
    $author = $post->user;

    throw_unless($author instanceof User, LogicException::class, 'The post has no author.');

    $this->actingAs($viewer);

    $this->get(route('profile.show', $author), inertiaPartialHeaders($this, 'profile/Profile', 'posts'))
        ->assertOk()
        ->assertJsonCount(0, 'props.posts.data');

    $this->get(
        route('profile.show', ['user' => $author, RefreshedPostProps::POST_PARAMETER => $post->id]),
        inertiaPartialHeaders($this, 'profile/Profile', 'refreshedPost'),
    )
        ->assertOk()
        ->assertJsonPath('props.refreshedPost', null);
});

it('delivers the posts to a partial reload as soon as the request is accepted', function (): void {
    $viewer = createUser();
    $profileUser = createUser();
    createPost($profileUser);

    $this->actingAs($viewer);
    $headers = [...inertiaPartialHeaders($this, 'profile/Profile', 'posts'), 'X-Inertia-Partial-Data' => 'canSeePosts,posts'];

    $this->get(route('profile.show', $profileUser), $headers)->assertJsonPath('props.canSeePosts', false);

    createFriendship($profileUser, $viewer);

    $this->get(route('profile.show', $profileUser), $headers)
        ->assertJsonPath('props.canSeePosts', true)
        ->assertJsonCount(1, 'props.posts.data');
});

it('shares the texts of the profile, the card and the comments', function (string $routeName): void {
    $user = createUserPreferring(PreferredLocale::SPANISH);

    $this->actingAs($user)
        ->get($routeName === 'profile.index' ? route('profile.index') : route('profile.show', createUser()))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('translations.profile/page.hidden.title', translatedTextIn(PreferredLocale::SPANISH, 'profile/page.hidden.title'))
            ->has('translations.post/card.content')
            ->has('translations.comment/thread.list'));
})->with(['profile.index', 'profile.show']);

it('never sends the email of the person to whoever visits their profile', function (string $relation): void {
    $viewer = createUser();
    $profileUser = authorRelatedTo($viewer, $relation);
    createPost($profileUser);

    $this->actingAs($viewer)
        ->get(route('profile.show', $profileUser))
        ->assertOk()
        ->assertDontSee($profileUser->email)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->missing('user.email')
            ->where('auth.user.email', $viewer->email));
})->with(['stranger', 'friend who sent the request', 'suspended friend']);

it('still sends their own email to the person', function (string $routeName): void {
    $user = createUser();

    $this->actingAs($user)
        ->get($routeName === 'profile.index' ? route('profile.index') : route('profile.show', $user))
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('user.email', $user->email));
})->with(['profile.index', 'profile.show']);
