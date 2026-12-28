import type { JSX, ReactNode, RefObject } from "react";

import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import { useCommentReplyThread } from "../hooks/thread/useCommentReplyThread";
import { useLinkedCommentFocus } from "../hooks/thread/useLinkedCommentFocus";
import type { Comment, DeletedComment } from "../types/comment";
import CommentCard, { CommentThreadLine } from "./CommentCard";
import { CommentLoadError, CommentSkeletonList } from "./CommentLoadStates";
import CommentComposer from "./forms/CommentComposer";

const MAX_REPLY_SKELETONS = 3;

interface CommentRepliesProps {
  comment: Comment;
  linkedId?: number;
  linkedReply?: Comment | null;
  onDeleted: (deletedComment: DeletedComment) => void;
  onRepliesCountChange: (delta: number) => void;
  onReplyDeleted?: (deletedReply: DeletedComment) => void;
  onReplyUpdated?: (replyId: number, content: string) => void;
  onUpdated: (content: string) => void;
  postId: number;
}

function CommentReplies(props: CommentRepliesProps): JSX.Element {
  const {
    comment,
    linkedId,
    linkedReply = null,
    onDeleted,
    onRepliesCountChange,
    onReplyDeleted,
    onReplyUpdated,
    onUpdated,
    postId,
  } = props;

  const { t, tChoice } = useTranslation();

  const {
    closeComposer,
    handleReplyDeleted,
    handleReplyPublished,
    handleReplyUpdated,
    hasFailed,
    hasLoaded,
    hasMoreReplies,
    isLoading,
    isOpen,
    isRestored,
    loadMoreReplies,
    openComposer,
    replies,
    replyTargetId,
    retryLoad,
    toggleReplies,
  } = useCommentReplyThread({
    comment,
    isLinkedThread: linkedId !== undefined,
    linkedReply,
    onRepliesCountChange,
    onReplyDeleted,
    onReplyUpdated,
  });

  const linkedRowRef = useLinkedCommentFocus({ hasLoaded, isRestored });

  const { repliesCount } = comment.repliesInfo;
  const hasReplies = repliesCount > 0;
  const isFirstLoad = isLoading && !hasLoaded;

  const renderComposer = (target: Comment): JSX.Element | null => {
    if (replyTargetId !== target.id) return null;

    return (
      <div className="relative pb-3">
        {hasReplies && (
          <span className="absolute inset-y-0 top-10.5 left-0 flex w-9 flex-col items-center">
            <CommentThreadLine />
          </span>
        )}

        <CommentComposer
          key={target.id}
          authorName={target.user?.name ?? t("comment/thread.card.deleted_author")}
          commentId={target.id}
          kind="reply"
          onCancel={closeComposer}
          onPublished={handleReplyPublished}
        />
      </div>
    );
  };

  return (
    <>
      <CommentRow isLinked={linkedId === comment.id} linkedRowRef={linkedRowRef}>
        <CommentCard
          comment={comment}
          hasThreadLine={hasReplies || replyTargetId === comment.id}
          onDeleted={onDeleted}
          onReply={(replyButton) => {
            openComposer(comment.id, replyButton);
          }}
          onUpdated={onUpdated}
          postId={postId}
        />
      </CommentRow>

      {renderComposer(comment)}

      {isOpen && (
        <>
          {replies.length > 0 && (
            <ul>
              {replies.map((reply) => (
                <li className="outline-none" key={reply.id} tabIndex={-1}>
                  <CommentRow isLinked={linkedId === reply.id} linkedRowRef={linkedRowRef}>
                    <CommentCard
                      comment={reply}
                      hasThreadLine
                      onDeleted={handleReplyDeleted}
                      onReply={(replyButton) => {
                        openComposer(reply.id, replyButton);
                      }}
                      onUpdated={(content) => {
                        handleReplyUpdated(reply.id, content);
                      }}
                      postId={postId}
                    />
                  </CommentRow>

                  {renderComposer(reply)}
                </li>
              ))}
            </ul>
          )}

          {isFirstLoad && (
            <CommentSkeletonList
              className="pb-3"
              commentSkeletonCount={Math.min(repliesCount, MAX_REPLY_SKELETONS)}
              label={t("comment/thread.replies.loading")}
            />
          )}

          {hasFailed && (
            <div className="flex gap-3">
              <span className="flex w-9 shrink-0 flex-col items-center">
                <CommentThreadLine />
              </span>

              <CommentLoadError
                className="mb-2 min-w-0 flex-1"
                message={
                  hasLoaded
                    ? t("comment/thread.replies.load_more_failed")
                    : t("comment/thread.replies.load_failed")
                }
                onRetry={retryLoad}
              />
            </div>
          )}
        </>
      )}

      {hasReplies && (
        <div className="flex gap-3">
          <span className="flex h-5 w-9 shrink-0 flex-col items-center">
            <CommentThreadLine />
          </span>

          <div className="flex flex-wrap gap-x-4">
            {isOpen && hasLoaded && hasMoreReplies && !hasFailed && (
              <Button
                aria-disabled={isLoading}
                className="cursor-pointer px-0"
                onClick={loadMoreReplies}
                type="button"
                variant="link"
              >
                {isLoading && <Spinner />}
                {isLoading
                  ? t("comment/thread.replies.loading_more")
                  : t("comment/thread.replies.show_more")}
              </Button>
            )}

            <Button
              aria-expanded={isOpen}
              className="cursor-pointer px-0"
              onClick={toggleReplies}
              type="button"
              variant="link"
            >
              {isOpen
                ? t("comment/thread.replies.hide")
                : tChoice("comment/thread.replies.show", repliesCount, { count: repliesCount })}
            </Button>
          </div>
        </div>
      )}
    </>
  );
}

interface CommentRowProps {
  children: ReactNode;
  isLinked: boolean;
  linkedRowRef: RefObject<HTMLDivElement | null>;
}

function CommentRow({ children, isLinked, linkedRowRef }: CommentRowProps): JSX.Element {
  if (!isLinked) return <>{children}</>;

  return (
    <div
      className={cn(
        "-mx-2 -mt-2 rounded-lg bg-primary/7 px-2 pt-2 outline-none",
        "motion-safe:duration-700 motion-safe:animate-in motion-safe:fade-in",
      )}
      ref={linkedRowRef}
      tabIndex={-1}
    >
      {children}
    </div>
  );
}

export default CommentReplies;
