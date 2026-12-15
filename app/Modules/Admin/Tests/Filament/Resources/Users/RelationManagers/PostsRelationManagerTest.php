<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Resources\Posts\PostResource;
use App\Modules\Admin\Filament\Resources\Users\Pages\ViewUser;
use App\Modules\Admin\Filament\Resources\Users\RelationManagers\PostsRelationManager;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Filament\Actions\ViewAction;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

/**
 * @return Testable<Component>
 */
function postsRelationManagerFor(User $user): Testable
{
    return Livewire::test(PostsRelationManager::class, [
        'ownerRecord' => $user,
        'pageClass' => ViewUser::class,
    ]);
}

it('loads the posts relation lazily and displays a loading skeleton', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $table = FilamentTableRecords::table(postsRelationManagerFor(createUser()))->getTable();

    expect(PostsRelationManager::isLazyLoaded())->toBeTrue()
        ->and($table->isLazyLoaded())->toBeFalse()
        ->and($table->hasLoadingSkeleton())->toBeTrue();
});

it('registers posts as a user resource relation', function (): void {
    expect(UserResource::getRelations())
        ->toContain(PostsRelationManager::class);
});

it('lists only the selected users posts with detail links', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $otherUser = createUser();
    $targetPost = createPost($targetUser, ['content' => 'Selected user post sentinel']);
    $foreignPost = createPost($otherUser, ['content' => 'Foreign user post sentinel']);

    postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSee(PostResource::getUrl('view', ['record' => $targetPost]), false)
        ->assertSeeText('Selected user post sentinel')
        ->assertDontSee(PostResource::getUrl('view', ['record' => $foreignPost]), false)
        ->assertDontSeeText('Foreign user post sentinel');
});

it('shows the selected users post image from the posts_images collection', function (): void {
    Storage::fake((string) config('media-library.disk_name'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $targetPost = createPost($targetUser, ['content' => 'Post image relation sentinel']);
    $targetPost->addMedia(UploadedFile::fake()->image('relation-post-image.jpg'))
        ->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);

    $testable = postsRelationManagerFor($targetUser)
        ->assertOk();
    $imageUrl = url($targetPost->getFirstMediaUrl(Post::POSTS_IMAGES_MEDIA_COLLECTION));

    expect($testable->html())->toContain($imageUrl);
});

it('shows the fallback for selected users posts without images', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $postWithoutImage = createPost($targetUser, ['content' => 'Post without image relation sentinel']);

    $testable = postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSeeText('Post without image relation sentinel');

    expect($testable->html())->toContain(asset('default-cover.svg'));
});

it('loads post images with one media query as the relation page size grows', function (): void {
    Storage::fake((string) config('media-library.disk_name'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();

    foreach (range(1, 24) as $sequence) {
        createPost($targetUser, ['content' => 'Post without image '.$sequence]);
    }

    $postWithImage = createPost($targetUser, ['content' => 'Post with image']);
    $postWithImage->addMedia(UploadedFile::fake()->image('relation-query-image.jpg'))
        ->toMediaCollection(Post::POSTS_IMAGES_MEDIA_COLLECTION);

    $imageUrl = url($postWithImage->getFirstMediaUrl(Post::POSTS_IMAGES_MEDIA_COLLECTION));
    $mediaQueries = [];

    DB::listen(static function (QueryExecuted $queryExecuted) use (&$mediaQueries): void {
        if (str_contains(strtolower($queryExecuted->sql), 'media')) {
            $mediaQueries[] = $queryExecuted->sql;
        }
    });

    $testable = postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSee(asset('default-cover.svg'), false);
    $defaultPageMediaQueries = $mediaQueries;
    $mediaQueries = [];

    $testable
        ->set('tableRecordsPerPage', 25)
        ->assertOk()
        ->assertSee($imageUrl, false)
        ->assertSee(asset('default-cover.svg'), false);
    $largerPageMediaQueries = $mediaQueries;

    expect($defaultPageMediaQueries)
        ->toHaveCount(1)
        ->and($largerPageMediaQueries)->toHaveCount(1);
});

it('paginates only the selected users posts', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $firstTargetPost = createPost($targetUser, ['content' => 'Target post 01']);
    $lastTargetPost = $firstTargetPost;

    foreach (range(2, 11) as $sequence) {
        $lastTargetPost = createPost($targetUser, [
            'content' => 'Target post '.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT),
        ]);
    }

    $testable = postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSeeText('Target post 11')
        ->assertDontSeeText('Target post 01')
        ->assertSeeText('Showing 1 to 10 of 11 results')
        ->call('setPage', 2)
        ->assertSeeText('Target post 01')
        ->assertDontSeeText('Target post 11');
});

it('links user posts to their read-only detail and hides their comments', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $targetPost = createPost($targetUser, ['content' => 'Selected post content sentinel']);
    createCommentOn($targetPost, attributes: ['content' => 'Root comment sentinel']);

    postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSee(PostResource::getUrl('view', ['record' => $targetPost]), false)
        ->assertDontSeeText('Root comment sentinel');
});

it('keeps the posts relation read only', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    createPost($targetUser);

    $component = postsRelationManagerFor($targetUser)
        ->assertOk()
        ->instance();

    throw_unless($component instanceof HasTable, LogicException::class, 'The posts component must expose a Filament table.');

    /** @var HasTable&Component $component */
    $table = $component->getTable();

    $recordActions = $table->getRecordActions();

    expect($recordActions)
        ->toHaveCount(1)
        ->and($recordActions[0])
        ->toBeInstanceOf(ViewAction::class)
        ->and($table->getHeaderActions())
        ->toBeEmpty()
        ->and($table->getToolbarActions())
        ->toBeEmpty();
});

it('does not load comment threads for posts with many comments and replies', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $user = createUser();
    $replyAuthor = createUser();

    $post = createPost($targetUser);

    foreach (range(1, 8) as $sequence) {
        $comment = createComment($user, [
            'commentable_id' => $post->getKey(),
            'commentable_type' => $post->getMorphClass(),
            'content' => 'Comment '.$sequence,
        ]);

        createComment($replyAuthor, [
            'commentable_id' => $comment->getKey(),
            'commentable_type' => $comment->getMorphClass(),
            'content' => 'Reply '.$sequence,
        ]);
    }

    $testable = postsRelationManagerFor($targetUser);

    $component = $testable->instance();

    throw_unless($component instanceof HasTable, LogicException::class, 'The posts relation must expose a Filament table.');

    /** @var HasTable&Component $tableComponent */
    $tableComponent = $component;

    foreach (FilamentTableRecords::visibleRecords($tableComponent, Post::class) as $visiblePost) {
        expect($visiblePost->relationLoaded('comments'))->toBeFalse();
    }
});

it('searches the selected users posts and sorts the content column', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $otherUser = createUser();
    $zetaPost = createPost($targetUser, ['content' => 'Target search Zeta']);
    $alphaPost = createPost($targetUser, ['content' => 'Target search Alpha']);
    createPost($targetUser, ['content' => 'Unrelated target post']);
    $foreignPost = createPost($otherUser, ['content' => 'Target search Foreign']);

    $testable = postsRelationManagerFor($targetUser)
        ->set('tableSearch', 'Target search');

    $component = FilamentTableRecords::table($testable);
    expect($component->getAllTableRecordsCount())
        ->toBe(2)
        ->and(FilamentTableRecords::visibleRecordKeys($component, Post::class))
        ->toContain(FilamentTableRecords::recordKey($alphaPost), FilamentTableRecords::recordKey($zetaPost))
        ->not->toContain(FilamentTableRecords::recordKey($foreignPost));

    $testable->call('sortTable', 'content', 'asc');

    $sortedRelationManager = FilamentTableRecords::table($testable);
    expect(FilamentTableRecords::visibleRecordKeys($sortedRelationManager, Post::class))
        ->toBe([
            FilamentTableRecords::recordKey($alphaPost),
            FilamentTableRecords::recordKey($zetaPost),
        ]);
});

it('filters the selected users posts by comment presence and creation date', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    $user = createUser();

    $post = createPost($targetUser, ['content' => 'Inside date range with comments']);
    $post->forceFill(['created_at' => '2026-01-15 12:00:00'])->save();

    createComment($user, [
        'commentable_id' => $post->getKey(),
        'commentable_type' => $post->getMorphClass(),
        'content' => 'Comment in range',
    ]);

    $withinRangeWithoutComments = createPost($targetUser, ['content' => 'Inside date range without comments']);
    $withinRangeWithoutComments->forceFill(['created_at' => '2026-01-18 12:00:00'])->save();

    $outsideRangeWithComments = createPost($targetUser, ['content' => 'Outside date range with comments']);
    $outsideRangeWithComments->forceFill(['created_at' => '2026-02-01 12:00:00'])->save();

    createComment($user, [
        'commentable_id' => $outsideRangeWithComments->getKey(),
        'commentable_type' => $outsideRangeWithComments->getMorphClass(),
        'content' => 'Comment outside range',
    ]);

    $testable = postsRelationManagerFor($targetUser)
        ->set('tableFilters.created_at.created_from', '2026-01-15')
        ->set('tableFilters.created_at.created_until', '2026-01-20')
        ->set('tableFilters.has_comments.value', true);

    $relationManager = FilamentTableRecords::table($testable);
    expect(FilamentTableRecords::visibleRecordKeys($relationManager, Post::class))
        ->toBe([FilamentTableRecords::recordKey($post)]);

    $testable->set('tableFilters.has_comments.value', false);

    $relationManager = FilamentTableRecords::table($testable);
    expect(FilamentTableRecords::visibleRecordKeys($relationManager, Post::class))
        ->toBe([FilamentTableRecords::recordKey($withinRangeWithoutComments)]);
});

it('forbids users without Posts permission from viewing the relation', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    $targetUser = createUser();

    postsRelationManagerFor($targetUser)
        ->assertForbidden();
});

it('forbids direct relation requests without User record access', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminPostsReader);

    $targetUser = createUser();

    postsRelationManagerFor($targetUser)
        ->assertForbidden();
});

it('shows the posts tab in Spanish without translating the post content', function (): void {
    app()->setLocale('es');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader, AdminRole::AdminPostsReader);

    $targetUser = createUser();
    createPost($targetUser, ['content' => 'Post content stays as written']);

    postsRelationManagerFor($targetUser)
        ->assertOk()
        ->assertSee('Imagen')
        ->assertSee('Publicación')
        ->assertSee('Creada el')
        ->assertSee('Comentarios')
        ->assertSee('Todas las publicaciones')
        ->assertSee('Desde')
        ->assertSee('Hasta')
        ->assertSee('alt="Imagen de la publicación"', false)
        ->assertSeeText('Post content stays as written')
        ->assertDontSee('Comment presence');

    expect(PostsRelationManager::getTitle($targetUser, ViewUser::class))->toBe('Publicaciones');
});
