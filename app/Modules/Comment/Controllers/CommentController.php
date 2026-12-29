<?php

declare(strict_types=1);

namespace App\Modules\Comment\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comment\Enums\CommentType;
use App\Modules\Comment\Events\CommentCreated;
use App\Modules\Comment\Events\CommentDeleted;
use App\Modules\Comment\Events\CommentUpdated;
use App\Modules\Comment\Models\Comment;
use App\Modules\Comment\Requests\CommentStoreRequest;
use App\Modules\Comment\Requests\CommentUpdateRequest;
use App\Modules\Comment\Resources\CommentResource;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CommentController extends Controller
{
    /**
     * Publish a comment on a post, or a reply to a comment, that the authenticated user may see.
     * The flash carries the new comment, so the page adds it to its list without loading it again.
     *
     * @throws ModelNotFoundException<Comment|Post> when the user may not see the post, with the same answer as an id that does not exist
     */
    public function store(CommentStoreRequest $commentStoreRequest): RedirectResponse
    {
        $user = $this->authenticatedUser($commentStoreRequest);

        /** @var class-string<Post | Comment> $modelType */
        $modelType = CommentType::from($commentStoreRequest->string('commentable_type')->toString())->modelClass();

        $target = $modelType::query()->findOrFail($commentStoreRequest->integer('commentable_id'));

        throw_unless(
            $target->isVisibleTo($user),
            new ModelNotFoundException()->setModel($target::class, [$target->id]),
        );

        $thread = $target;
        $repliedToUserId = null;

        if ($target instanceof Comment && $target->commentable_type === CommentType::COMMENT) {
            $thread = Comment::withTrashed()->findOrFail($target->commentable_id);
            $repliedToUserId = $target->user_id;
        }

        $comment = $thread->comments()->create([
            'user_id' => $user->id,
            'replied_to_user_id' => $repliedToUserId,
            'content' => $commentStoreRequest->string('content')->toString(),
        ]);

        event(new CommentCreated($comment, $user, $target instanceof Comment ? $target->id : null));

        return Inertia::flash([
            'type' => 'success',
            'message' => TranslatedText::of('comment/thread.messages.created'),
            'comment' => new CommentResource($comment->load(['user.media', 'repliedToUser:id,name']))->resolve($commentStoreRequest),
        ])->back();
    }

    #[Authorize('update', 'comment')]
    public function update(CommentUpdateRequest $commentUpdateRequest, Comment $comment): RedirectResponse
    {
        $content = $commentUpdateRequest->string('content')->toString();

        if ($comment->content !== $content) {
            $comment->update(['content' => $content, 'edited_at' => now()]);

            event(new CommentUpdated($comment, $this->authenticatedUser($commentUpdateRequest)));
        }

        return Inertia::flash([
            'type' => 'success',
            'message' => TranslatedText::of('comment/thread.messages.updated'),
        ])->back();
    }

    /**
     * Delete the comment. The flash tells whether it is gone for good or stays as a deleted comment that keeps its replies.
     */
    #[Authorize('delete', 'comment')]
    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        $user = $this->authenticatedUser($request);

        $deletedPermanently = DB::transaction(function () use ($comment): bool {
            if ($comment->comments()->exists()) {
                $comment->delete();

                return false;
            }

            $this->forceDeleteWithLikes($comment);

            $this->forceDeleteEmptiedParent($comment);

            return true;
        });

        event(new CommentDeleted($comment, $user, $deletedPermanently));

        return Inertia::flash([
            'type' => 'success',
            'message' => TranslatedText::of('comment/thread.messages.deleted'),
            'deletedComment' => ['id' => $comment->id, 'permanently' => $deletedPermanently],
        ])->back();
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * Delete the comment for good along with its likes, which have no foreign key to cascade.
     */
    private function forceDeleteWithLikes(Comment $comment): void
    {
        $comment->likes()->delete();

        $comment->forceDelete();
    }

    /**
     * Remove a deleted parent that just lost its last reply, so no empty tombstone is left behind.
     */
    private function forceDeleteEmptiedParent(Comment $comment): void
    {
        if ($comment->commentable_type !== CommentType::COMMENT) {
            return;
        }

        $parent = Comment::withTrashed()->find($comment->commentable_id);

        if ($parent instanceof Comment && $parent->trashed() && ! $parent->comments()->exists()) {
            $this->forceDeleteWithLikes($parent);
        }
    }
}
