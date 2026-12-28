<?php

declare(strict_types=1);

use App\Modules\Comment\Models\Comment;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\PreferredLocale;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Tests\TestCase;

const THREAD_SCROLL_TOP = 'document.querySelector("[scroll-region]").scrollTop';

const THREAD_LISTED_COMMENTS = 'document.querySelectorAll("[scroll-region] section > ul > li").length';

/**
 * The text of the post page or of its comments, in the language of the test users.
 */
function threadText(string $key): string
{
    return translatedTextIn(PreferredLocale::ENGLISH, $key);
}

/**
 * Stop the feed with the link to the comments of the post in the middle of the screen and return that position.
 */
function scrollFeedToCommentsLink(AwaitableWebpage|Webpage $webpage, string $commentsLink): int
{
    $webpage->assertPresent($commentsLink)
        ->assertScript('window.history.state?.scrollRegions !== undefined');

    // The posts are measured while the list moves, so one jump may not leave the link in the middle.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $webpage->script("document.querySelector('{$commentsLink}').scrollIntoView({ block: 'center' })");
        $webpage->wait(0.3);
    }

    /** @var int|float $scrollTop */
    $scrollTop = $webpage->script(THREAD_SCROLL_TOP);

    return (int) round($scrollTop);
}

it('comments, replies, edits, deletes and goes back to the same place of the feed', function (int $width, int $height): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $user = createUser();

    $posts = array_map(
        static fn (int $position): Post => createPost($user, ['content' => sprintf('Feed post %02d. ', $position).str_repeat('Some words of the post. ', 25)]),
        range(1, 8),
    );
    $post = $posts[4];

    foreach (range(1, 12) as $position) {
        createCommentOn($post, attributes: ['content' => sprintf('Old comment %02d', $position)]);
    }

    $testCase->actingAs($user);

    $commentsLink = 'a[href$="/posts/'.$post->id.'"][aria-label*=" comments. "]';

    $webpage = visit(route('home', absolute: false))
        ->resize($width, $height)
        ->assertSee('Feed post 08.');

    $feedScrollTop = scrollFeedToCommentsLink($webpage, $commentsLink);

    expect($feedScrollTop)->toBeGreaterThan(200);

    $webpage->click($commentsLink)
        ->assertPathIs("/posts/{$post->id}")
        ->assertSee('Old comment 12')
        ->assertScript(THREAD_LISTED_COMMENTS, 10);

    // Inertia moves the page to the top right after it opens, so one jump may be undone before it loads the next page.
    for ($attempt = 0; $attempt < 20 && $webpage->script(THREAD_LISTED_COMMENTS) !== 12; $attempt++) {
        $webpage->script('document.querySelector("[scroll-region]").scrollTo(0, 100000)');
        $webpage->wait(0.1);
    }

    $webpage->assertSee('Old comment 01')
        ->type('textarea[aria-label="'.threadText('comment/thread.composer.comment_label').'"]', 'My new comment')
        ->click('form:has(textarea) button[type=submit]:has-text("'.threadText('comment/thread.composer.publish').'")')
        ->assertSeeIn('[scroll-region] section > ul > li:first-child', 'My new comment')
        ->assertScript(THREAD_LISTED_COMMENTS, 13)
        ->assertSee('Old comment 01')
        ->assertSee('13 comments');

    $replyForm = 'form:has(textarea[aria-label^="Your reply to"])';

    $webpage->click('article:has-text("My new comment") button[aria-label^="Reply to"]')
        ->type($replyForm.' textarea', 'My answer')
        ->click($replyForm.' button[type=submit]')
        ->assertSeeIn('[scroll-region] section > ul > li:first-child li', 'My answer')
        ->assertSee('14 comments');

    $editForm = 'form:has(textarea[aria-label="'.threadText('comment/thread.composer.edit_label').'"])';

    $webpage->click('article:has-text("My new comment") button[aria-haspopup=menu]')
        ->click('[role=menuitem]:has-text("'.threadText('comment/thread.menu.edit').'")')
        ->type($editForm.' textarea', 'My corrected comment')
        ->click($editForm.' button[type=submit]')
        ->assertSee('My corrected comment')
        ->assertDontSee('My new comment');

    $webpage->click('article:has-text("My answer") button[aria-haspopup=menu]')
        ->click('[role=menuitem]:has-text("'.threadText('comment/thread.menu.delete').'")')
        ->click('[role=dialog] button[type=submit]')
        ->assertDontSee('My answer')
        ->assertSee('13 comments')
        ->assertScript(THREAD_LISTED_COMMENTS, 13)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $webpage->click('a[aria-label="'.threadText('post/card.page.back').'"]')
        ->assertPathIs('/home')
        ->assertPresent('a[href$="/posts/'.$post->id.'"][aria-label^="13 comments. "]')
        ->wait(0.5);

    /** @var int|float $restoredScrollTop */
    $restoredScrollTop = $webpage->script(THREAD_SCROLL_TOP);

    expect(abs($restoredScrollTop - $feedScrollTop))->toBeLessThanOrEqual(2)
        ->and(Comment::query()->where('content', 'My corrected comment')->count())->toBe(1)
        ->and(Comment::query()->where('content', 'My answer')->count())->toBe(0);

    $webpage->assertNoJavaScriptErrors();
})->with([
    'on a computer' => [1280, 800],
    'on a phone' => [390, 844],
]);
