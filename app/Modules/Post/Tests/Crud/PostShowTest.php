<?php

declare(strict_types=1);

use App\Modules\Comment\Props\PostCommentsProps;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Count the queries of the page of the given post for the given user.
 */
function countPostPageQueries(TestCase $testCase, Post $post, User $user): int
{
    $testCase->actingAs($user);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $testCase->get(route('posts.show', $post))->assertOk();

    $queries = count(DB::connection()->getQueryLog());
    DB::disableQueryLog();

    return $queries;
}

it('shows the post and the first page of its comments to a friend of the author', function (): void {
    $author = createUser();
    $post = createPost($author, ['content' => 'A post with a comment thread.']);
    $viewer = createViewerOf($post);
    $comments = createCommentsOn($post, 11);
    createCommentOn($comments[10], $viewer);
    createLike($viewer, $post);

    $this->actingAs($viewer)
        ->get(route('posts.show', $post))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('post/Show', shouldExist: false)
            ->has('post', fn (Assert $postAssert): Assert => $postAssert
                ->where('id', $post->id)
                ->where('content', 'A post with a comment thread.')
                ->where('commentsCount', 12)
                ->where('likesInfo', ['count' => 1, 'likedByMe' => true])
                ->where('user.id', $author->id)
                ->etc()
            )
            ->has('comments.data', 10)
            ->where('comments.data.0.id', $comments[10]->id)
            ->where('commentSort', 'newest')
            ->where('linkedComment', null)
            ->missing('replies')
        );
});

it('shows the author their own post', function (): void {
    $author = createUser();

    $this->actingAs($author)
        ->get(route('posts.show', createPost($author)))
        ->assertInertia(fn (Assert $assert): Assert => $assert->has('post')->has('comments.data', 0));
});

it('sends the cursor of the next page so the list can load more while scrolling', function (): void {
    $author = createUser();
    $post = createPost($author);
    createCommentsOn($post, 11);

    $this->actingAs($author);
    $testResponse = $this->get(route('posts.show', $post), inertiaPartialHeaders($this, 'post/Show', 'comments'))->assertOk();

    expect($testResponse->json('scrollProps.comments'))->toMatchArray([
        'pageName' => PostCommentsProps::COMMENTS_CURSOR,
        'previousPage' => null,
        'nextPage' => $testResponse->json('props.comments.next_cursor'),
    ])
        ->and($testResponse->json('scrollProps.comments.nextPage'))->toBeString();
});

it('delivers the replies of a comment only on request', function (): void {
    $author = createUser();
    $post = createPost($author);
    $comment = createCommentOn($post);
    $reply = createCommentOn($comment);

    $this->actingAs($author);

    $this->get(
        route('posts.show', ['post' => $post, PostCommentsProps::REPLIES_PARAMETER => $comment->id]),
        inertiaPartialHeaders($this, 'post/Show', 'replies'),
    )
        ->assertOk()
        ->assertJsonPath('props.replies.data.0.id', $reply->id)
        ->assertJsonMissingPath('props.comments');
});

it('reloads the counters of the post without reading its comments', function (): void {
    $author = createUser();
    $post = createPost($author);
    createCommentOn($post);

    $this->actingAs($author);
    $headers = inertiaPartialHeaders($this, 'post/Show', 'post');

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(route('posts.show', $post), $headers)
        ->assertOk()
        ->assertJsonPath('props.post.commentsCount', 1)
        ->assertJsonMissingPath('props.comments');

    $commentQueries = array_filter(
        array_column(DB::connection()->getQueryLog(), 'query'),
        static fn (string $query): bool => str_contains($query, 'from `comments`') && ! str_contains($query, 'from `posts`'),
    );
    DB::disableQueryLog();

    expect($commentQueries)->toBeEmpty();
});

it('uses the same number of queries however many comments and authors there are', function (): void {
    $author = createUser();
    $smallPost = createPost($author);
    createCommentOn($smallPost);
    $largePost = createPost($author);

    foreach (createCommentsOn($largePost, 10) as $comment) {
        createCommentOn($comment);
        createLike(createUser(), $comment);
    }

    countPostPageQueries($this, $smallPost, $author);

    expect(countPostPageQueries($this, $largePost, $author))->toBe(countPostPageQueries($this, $smallPost, $author));
});

it('sends the texts of the card and of the comments in the language of the person', function (PreferredLocale $preferredLocale): void {
    $user = createUserPreferring($preferredLocale);

    $this->actingAs($user)
        ->get(route('posts.show', createPost($user)))
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('translations.post/card.page.back', translatedTextIn($preferredLocale, 'post/card.page.back'))
            ->where('translations.comment/thread.list.title', translatedTextIn($preferredLocale, 'comment/thread.list.title')));
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);

it('answers 404 to whoever cannot see the post', function (string $relation): void {
    $viewer = createUser();
    $post = createPost(authorRelatedTo($viewer, $relation));
    createCommentOn($post);

    $this->actingAs($viewer)->get(route('posts.show', $post))->assertNotFound();
})->with([
    'a stranger' => ['stranger'],
    'a sent request' => ['sent request'],
    'a received request' => ['received request'],
    'a removed friend' => ['removed friend'],
    'a suspended friend' => ['suspended friend'],
]);

it('answers 404 to a partial reload of the comments of a hidden post', function (string $prop): void {
    $post = createPost();
    $comment = createCommentOn($post);

    $this->actingAs(createUser());

    $this->get(
        route('posts.show', ['post' => $post, PostCommentsProps::REPLIES_PARAMETER => $comment->id]),
        inertiaPartialHeaders($this, 'post/Show', $prop),
    )->assertNotFound();
})->with(['post', 'comments', 'replies', 'linkedComment']);

it('answers the same for a hidden post as for one that does not exist', function (): void {
    config(['app.debug' => false]);
    $post = createPost();
    $url = route('posts.show', $post);

    $this->actingAs(createUser());
    $hiddenResponse = $this->getJson($url)->assertNotFound();

    $post->delete();
    $missingResponse = $this->getJson($url)->assertNotFound();

    expect($hiddenResponse->getContent())->toBe($missingResponse->getContent());
});

it('returns not found for a missing or deleted post', function (): void {
    $user = createUser();
    $deletedPost = createPost($user);
    $deletedPost->delete();

    $this->actingAs($user)
        ->get(route('posts.show', ['post' => 999999]))
        ->assertNotFound();

    $this->get(route('posts.show', ['post' => $deletedPost->id]))
        ->assertNotFound();
});

it('redirects a guest to login when opening a post', function (): void {
    $post = createPost();

    $this->get(route('posts.show', ['post' => $post]))
        ->assertRedirect(route('login'));
});
