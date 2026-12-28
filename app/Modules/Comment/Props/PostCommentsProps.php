<?php

declare(strict_types=1);

namespace App\Modules\Comment\Props;

use App\Modules\Comment\Enums\CommentSort;
use App\Modules\Comment\Enums\CommentType;
use App\Modules\Comment\Models\Comment;
use App\Modules\Comment\Resources\CommentResource;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

/**
 * The comments of the post page. The page must check that the viewer may see the post before using it.
 */
final readonly class PostCommentsProps implements ProvidesInertiaProperties
{
    public const string SORT_PARAMETER = 'sort';

    public const string LINKED_COMMENT_PARAMETER = 'comment';

    public const string COMMENTS_CURSOR = 'comments_cursor';

    public const string REPLIES_PARAMETER = 'replies_comment';

    public const string REPLIES_CURSOR = 'replies_cursor';

    private const string THROTTLE_PREFIX = 'comments.index';

    private const int THROTTLE_MAX_ATTEMPTS = 60;

    private const int THROTTLE_DECAY_SECONDS = 60;

    private const int PER_PAGE = 10;

    public function __construct(private Request $request, private Post $post) {}

    /**
     * Expose the first page of comments, their order, the comment named by the URL and, only on request, the replies of a comment.
     *
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'comments' => Inertia::scroll(fn (): CursorPaginator => $this->comments()),
            'commentSort' => $this->sort()->value,
            'linkedComment' => $this->linkedComment(...),
            'replies' => Inertia::optional(fn (): CursorPaginator => $this->replies()),
        ];
    }

    /**
     * Page the comments of the post in the requested order, without the linked one, which the page shows on its own.
     *
     * @return CursorPaginator<int, array<array-key, mixed>>
     */
    private function comments(): CursorPaginator
    {
        $this->consumeThrottleBudget();

        $linkedThreadId = $this->linkedThread()['comment']->id ?? null;

        $comments = $this->withDetails($this->post->comments()->withTrashed())
            ->orderBy('id', $this->sort()->direction());

        if ($linkedThreadId !== null) {
            $comments->whereKeyNot($linkedThreadId);
        }

        return $this->paginate($comments, self::COMMENTS_CURSOR);
    }

    /**
     * Page the replies of the requested comment, oldest first, answering 404 when it is not a comment of this post.
     *
     * @return CursorPaginator<int, array<array-key, mixed>>
     */
    private function replies(): CursorPaginator
    {
        $this->consumeThrottleBudget();

        $commentId = $this->positiveInteger(self::REPLIES_PARAMETER);

        abort_if($commentId === null, 404);

        $comment = $this->post->comments()->withTrashed()->findOrFail($commentId);

        return $this->paginate(
            $this->withDetails($comment->comments()->withTrashed())->orderBy('id'),
            self::REPLIES_CURSOR,
        );
    }

    /**
     * Serialize the comment named by the URL and, when the URL names a reply, that reply too.
     *
     * @return array{comment: array<array-key, mixed>, reply: array<array-key, mixed>|null}|null
     */
    private function linkedComment(): ?array
    {
        $linkedThread = $this->linkedThread();

        if ($linkedThread === null) {
            return null;
        }

        return [
            'comment' => $this->serialize($linkedThread['comment']),
            'reply' => $linkedThread['reply'] instanceof Comment ? $this->serialize($linkedThread['reply']) : null,
        ];
    }

    /**
     * Find the comment named by the URL once per request. It is null when the id is not valid, was deleted
     * or belongs to another post; a reply is still found under a deleted comment.
     *
     * @return array{comment: Comment, reply: Comment|null}|null
     */
    private function linkedThread(): ?array
    {
        return once(function (): ?array {
            $linkedId = $this->positiveInteger(self::LINKED_COMMENT_PARAMETER);
            $target = $linkedId === null ? null : Comment::query()->find($linkedId);

            if (! $target instanceof Comment) {
                return null;
            }

            $isReply = $target->commentable_type === CommentType::COMMENT;

            $comment = $this->withDetails($this->post->comments()->withTrashed())
                ->find($isReply ? $target->commentable_id : $target->id);

            if (! $comment instanceof Comment) {
                return null;
            }

            return [
                'comment' => $comment,
                'reply' => $isReply ? $this->withDetails($comment->comments())->find($target->id) : null,
            ];
        });
    }

    /**
     * Preload everything the resource reads, so the number of queries does not depend on how many comments there are.
     *
     * @template TParent of Post|Comment
     *
     * @param  MorphMany<Comment, TParent>  $comments
     * @return MorphMany<Comment, TParent>
     */
    private function withDetails(MorphMany $comments): MorphMany
    {
        $viewer = $this->viewer();

        return $comments
            ->with(['user.media', 'repliedToUser:id,name'])
            ->withCount(['comments', 'likes'])
            ->withExists(['likes as liked_by_me' => fn (Builder $builder): Builder => $builder->whereBelongsTo($viewer)]);
    }

    /**
     * @template TParent of Post|Comment
     *
     * @param  MorphMany<Comment, TParent>  $comments
     * @return CursorPaginator<int, array<array-key, mixed>>
     */
    private function paginate(MorphMany $comments, string $cursorName): CursorPaginator
    {
        $encodedCursor = $this->request->query($cursorName);

        return $comments
            ->cursorPaginate(
                perPage: self::PER_PAGE,
                cursorName: $cursorName,
                cursor: \is_string($encodedCursor) ? Cursor::fromEncoded($encodedCursor) : null,
            )
            ->through($this->serialize(...));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function serialize(Comment $comment): array
    {
        return new CommentResource($comment)->resolve($this->request);
    }

    /**
     * Read the order from the query string, newest first when it is missing or unknown.
     */
    private function sort(): CommentSort
    {
        $sort = $this->request->query(self::SORT_PARAMETER);

        return (\is_string($sort) ? CommentSort::tryFrom($sort) : null) ?? CommentSort::Newest;
    }

    /**
     * Read an id from the query string, or null when it is not a positive integer.
     */
    private function positiveInteger(string $parameter): ?int
    {
        $value = filter_var($this->request->query($parameter), FILTER_VALIDATE_INT);

        return $value === false || $value < 1 ? null : $value;
    }

    private function viewer(): User
    {
        $user = $this->request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * Count this load against the per-user budget, answering 429 once it is spent.
     */
    private function consumeThrottleBudget(): void
    {
        $throttleKey = self::THROTTLE_PREFIX.'|'.$this->viewer()->id;

        if (RateLimiter::tooManyAttempts($throttleKey, self::THROTTLE_MAX_ATTEMPTS)) {
            throw new ThrottleRequestsException(
                'Too Many Attempts.',
                null,
                ['Retry-After' => (string) RateLimiter::availableIn($throttleKey)],
            );
        }

        RateLimiter::increment($throttleKey, self::THROTTLE_DECAY_SECONDS);
    }
}
