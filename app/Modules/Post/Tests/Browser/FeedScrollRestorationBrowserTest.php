<?php

declare(strict_types=1);

use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Tests\TestCase;

const FEED_CONTAINER = 'document.querySelector("[data-index]").closest(".overflow-y-auto")';

const FEED_SCROLL_TOP = '(document.querySelector("[data-index]")?.closest(".overflow-y-auto").scrollTop ?? -1)';

const FEED_LOADED_POSTS = 'window.history.state.page.props.posts.data.length';

/**
 * The index of the first post in view and how many pixels of it are already above the container.
 */
const FEED_FIRST_POST_IN_VIEW = '(() => {
    const container = '.FEED_CONTAINER.';
    const containerTop = container.getBoundingClientRect().top;
    const firstRow = [...document.querySelectorAll("[data-index]")]
        .sort((first, second) => first.dataset.index - second.dataset.index)
        .find((row) => row.getBoundingClientRect().bottom > containerTop + 1);

    return { index: Number(firstRow.dataset.index), hidden: Math.round(containerTop - firstRow.getBoundingClientRect().top) };
})()';

/**
 * The images of the posts that are drawn, without the profile pictures.
 */
const FEED_POST_IMAGES = '[...document.querySelectorAll("[data-index] img[src*=\"/posts/\"]")]';

/**
 * The largest gap or overlap, in pixels, between two consecutive posts of the list.
 */
const FEED_LARGEST_GAP = '(() => {
    const rows = [...document.querySelectorAll("[data-index]")]
        .sort((first, second) => first.dataset.index - second.dataset.index)
        .map((row) => row.getBoundingClientRect());

    return Math.max(...rows.slice(1).map((row, position) => Math.abs(row.top - rows[position].bottom)));
})()';

/**
 * Keep the media files of the test in a fake disk, away from the ones in `storage/app/private`.
 * The browser may not store them, so the images load again, after their posts are measured, on every render.
 */
function keepFakeMediaUncached(): void
{
    Storage::fake(config()->string('media-library.private_disk_name'));

    Event::listen(function (RequestHandled $requestHandled): void {
        if ($requestHandled->request->routeIs('posts.image')) {
            $requestHandled->response->headers->set('Cache-Control', 'no-store');
        }
    });
}

/**
 * Sign in a user whose feed has three pages of posts with very different heights, none close to the estimated one.
 */
function signInWithLongFeed(TestCase $testCase, bool $withImages = false): User
{
    if ($withImages) {
        keepFakeMediaUncached();
    }

    $user = createUser();

    foreach (range(1, 25) as $position) {
        $post = createPost($user, ['content' => sprintf('Feed post %02d. ', $position).str_repeat('Some words of the post. ', 20 + ($position % 5) * 40)]);

        if ($withImages) {
            $post->addMedia(UploadedFile::fake()->image('post.jpg', 1200, 800))->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);
        }
    }

    $testCase->actingAs($user);

    return $user;
}

/**
 * Load the second page of the open feed and stop in the middle of a post of that page.
 */
function scrollFeedToSecondPage(AwaitableWebpage|Webpage $webpage): void
{
    // Inertia moves the container to the top once, right after the first render, and then saves its position.
    $webpage->assertScript('window.history.state?.scrollRegions !== undefined');

    // The list grows while its posts are measured, so one jump may stop before the end that loads the next page.
    for ($attempt = 0; $attempt < 20 && $webpage->script(FEED_LOADED_POSTS) < 20; $attempt++) {
        $webpage->script(FEED_CONTAINER.'.scrollTo(0, 100000)');
        $webpage->wait(0.1);
    }

    $webpage->assertScript(FEED_LOADED_POSTS.' >= 20');
    $webpage->script(FEED_CONTAINER.'.scrollBy(0, 900)');
    $webpage->wait(1);
}

it('shows the same post of the second page after going to another page and back', function (bool $withImages): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    signInWithLongFeed($testCase, $withImages);

    $webpage = visit(route('home', absolute: false))->assertSee('Feed post 25.');
    scrollFeedToSecondPage($webpage);

    // Stop with the end of the first post in view: it stays in view while its image loads, which is when the list could jump.
    $webpage->script('(() => {
        const container = '.FEED_CONTAINER.';
        const row = document.querySelector("[data-index=\\"11\\"]");
        const { bottom, height } = row.getBoundingClientRect();
        container.scrollBy(0, bottom - container.getBoundingClientRect().top - Math.min(550, height - 50));
    })()');
    $webpage->wait(1);

    /** @var array{index: int, hidden: int} $firstPostInView */
    $firstPostInView = $webpage->script(FEED_FIRST_POST_IN_VIEW);

    expect($firstPostInView['index'])->toBe(11);

    $webpage->click('a[href$="/friendships"]')
        ->assertPathIs('/friendships');

    // A new document has no images in memory, so they load after the posts are measured, as they do on a slow connection.
    $webpage->refresh()
        ->assertPathIs('/friendships')
        ->assertScript('window.history.state?.scrollRegions !== undefined')
        ->back();

    $webpage->assertPathIs('/home')
        ->assertScript(FEED_SCROLL_TOP.' > 0')
        ->wait(1);

    /** @var array{index: int, hidden: int} $restoredPostInView */
    $restoredPostInView = $webpage->script(FEED_FIRST_POST_IN_VIEW);

    expect($restoredPostInView['index'])->toBe($firstPostInView['index'])
        ->and(abs($restoredPostInView['hidden'] - $firstPostInView['hidden']))->toBeLessThanOrEqual(2)
        ->and($webpage->script(FEED_LARGEST_GAP))->toBeLessThanOrEqual(1);

    if ($withImages) {
        $webpage->assertScript(FEED_POST_IMAGES.'.some((image) => image.naturalWidth === 1200)');
    }

    $webpage->assertNoJavaScriptErrors();
})->with(['text only' => false, 'with images' => true]);

it('starts at the top when the feed is opened again from the menu', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    signInWithLongFeed($testCase);

    $webpage = visit(route('home', absolute: false))->assertSee('Feed post 25.');
    scrollFeedToSecondPage($webpage);

    $webpage->click('a[href$="/friendships"]')
        ->assertPathIs('/friendships')
        ->click('a[href$="/home"]')
        ->assertPathIs('/home')
        ->assertSee('Feed post 25.')
        ->assertScript(FEED_SCROLL_TOP, 0)
        ->assertNoJavaScriptErrors();
});

it('measures the posts again when the saved heights no longer match', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    signInWithLongFeed($testCase);

    $webpage = visit(route('home', absolute: false))->assertSee('Feed post 25.');
    scrollFeedToSecondPage($webpage);

    $webpage->click('a[href$="/friendships"]')
        ->assertPathIs('/friendships')
        ->resize(700, 720)
        ->back();

    $webpage->assertPathIs('/home')
        ->assertScript(FEED_SCROLL_TOP.' > 0')
        ->wait(1);

    expect($webpage->script(FEED_LARGEST_GAP))->toBeLessThanOrEqual(1);

    $webpage->assertNoJavaScriptErrors();
});

it('does not overlap posts whose image takes its space before it finishes loading', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    signInWithLongFeed($testCase, withImages: true);

    $webpage = visit(route('friendships.index', absolute: false))
        ->assertScript('window.history.state?.scrollRegions !== undefined');

    // A slow image grows its post as soon as its size is known, while the browser still reports it as loading.
    $webpage->script('Object.defineProperty(HTMLImageElement.prototype, "complete", { get: () => false })');

    $webpage->click('a[href$="/home"]')
        ->assertPathIs('/home')
        ->assertSee('Feed post 25.')
        ->assertScript(FEED_POST_IMAGES.'.length > 0')
        ->assertScript(FEED_POST_IMAGES.'.every((image) => image.naturalWidth === 1200)')
        ->wait(1);

    expect($webpage->script(FEED_LARGEST_GAP))->toBeLessThanOrEqual(1);

    $webpage->assertNoJavaScriptErrors();
});
