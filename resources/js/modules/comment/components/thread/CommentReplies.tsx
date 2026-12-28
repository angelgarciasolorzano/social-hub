import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import { MAX_REPLY_SKELETONS } from "../../constants/commentThread";
import { useCommentReplyThread } from "../../hooks/thread/useCommentReplyThread";
import { useLinkedCommentFocus } from "../../hooks/thread/useLinkedCommentFocus";
import type { Comment, DeletedComment } from "../../types/comment";
import CommentCard from "../card/CommentCard";
import CommentSkeletonList from "../skeleton/CommentSkeletonList";
import CommentLoadError from "../ui/CommentLoadError";
import CommentRow from "../ui/CommentRow";
import CommentThreadLine from "../ui/CommentThreadLine";
import CommentRepliesActions from "./CommentRepliesActions";
import CommentReplyComposer from "./CommentReplyComposer";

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

  const { t } = useTranslation();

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

      {replyTargetId === comment.id && (
        <CommentReplyComposer
          hasThreadLine={hasReplies}
          onCancel={closeComposer}
          onPublished={handleReplyPublished}
          target={comment}
        />
      )}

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

                  {replyTargetId === reply.id && (
                    <CommentReplyComposer
                      hasThreadLine={hasReplies}
                      onCancel={closeComposer}
                      onPublished={handleReplyPublished}
                      target={reply}
                    />
                  )}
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
        <CommentRepliesActions
          canLoadMore={isOpen && hasLoaded && hasMoreReplies && !hasFailed}
          isLoading={isLoading}
          isOpen={isOpen}
          onLoadMore={loadMoreReplies}
          onToggle={toggleReplies}
          repliesCount={repliesCount}
        />
      )}
    </>
  );
}

export default CommentReplies;
