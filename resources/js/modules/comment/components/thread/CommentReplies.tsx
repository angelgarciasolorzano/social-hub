import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import { MAX_REPLY_SKELETONS } from "../../constants/commentThread";
import type { CommentDrafts } from "../../hooks/thread/useCommentDrafts";
import { useCommentReplyThread } from "../../hooks/thread/useCommentReplyThread";
import { useLinkedCommentFocus } from "../../hooks/thread/useLinkedCommentFocus";
import type { Comment, DeletedComment } from "../../types/comment";
import CommentCard from "../card/CommentCard";
import CommentComposerDialog from "../dialog/CommentComposerDialog";
import CommentSkeletonList from "../skeleton/CommentSkeletonList";
import CommentLoadError from "../ui/CommentLoadError";
import CommentRow from "../ui/CommentRow";
import CommentThreadCurve from "../ui/CommentThreadCurve";
import CommentRepliesActions from "./CommentRepliesActions";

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
  replyDrafts: CommentDrafts;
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
    replyDrafts,
  } = props;

  const { t } = useTranslation();

  const {
    closeReplyDialog,
    handleReplyDeleted,
    handleReplyPublished,
    handleReplyUpdated,
    hasFailed,
    hasLoaded,
    hasMoreReplies,
    isLoading,
    isOpen,
    isReplyDialogOpen,
    isRestored,
    loadMoreReplies,
    openReplyDialog,
    replies,
    replyButton,
    replyTarget,
    retryLoad,
    toggleReplies,
  } = useCommentReplyThread({
    comment,
    isLinkedThread: linkedId !== undefined,
    linkedReply,
    onRepliesCountChange,
    onReplyDeleted,
    onReplyUpdated,
    replyDrafts,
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
          hasThreadLine={hasReplies}
          onDeleted={onDeleted}
          onReply={(replyButton) => {
            openReplyDialog(comment, replyButton);
          }}
          onUpdated={onUpdated}
          postId={postId}
        />
      </CommentRow>

      {isOpen && (
        <>
          {replies.length > 0 && (
            <ul>
              {replies.map((reply, replyPosition) => (
                <li className="relative pl-12 outline-none" key={reply.id} tabIndex={-1}>
                  {replyPosition === 0 && <CommentThreadCurve />}

                  <CommentRow isLinked={linkedId === reply.id} linkedRowRef={linkedRowRef}>
                    <CommentCard
                      comment={reply}
                      hasThreadLine={replyPosition < replies.length - 1}
                      isReply
                      onDeleted={handleReplyDeleted}
                      onReply={(replyButton) => {
                        openReplyDialog(reply, replyButton);
                      }}
                      onUpdated={(content) => {
                        handleReplyUpdated(reply.id, content);
                      }}
                      postId={postId}
                    />
                  </CommentRow>
                </li>
              ))}
            </ul>
          )}

          {isFirstLoad && (
            <div className="relative pl-12">
              {replies.length === 0 && <CommentThreadCurve className="h-6.25" />}

              <CommentSkeletonList
                className="pb-3"
                commentSkeletonCount={Math.min(repliesCount, MAX_REPLY_SKELETONS)}
                label={t("comment/thread.replies.loading")}
              />
            </div>
          )}

          {hasFailed && (
            <div className="relative pl-12">
              {replies.length === 0 && <CommentThreadCurve className="h-6.25" />}

              <CommentLoadError
                className="mb-2"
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

      {replyTarget !== null && (
        <CommentComposerDialog
          key={replyTarget.id}
          composer={{
            authorName: replyTarget.user?.name ?? t("comment/thread.card.deleted_author"),
            commentId: replyTarget.id,
            initialContent: replyDrafts.drafts[replyTarget.id] ?? "",
            kind: "reply",
            onPublished: handleReplyPublished,
          }}
          isOpen={isReplyDialogOpen}
          onClose={closeReplyDialog}
          quotedAuthor={replyTarget.user}
          quotedContent={replyTarget.content ?? ""}
          quotedCreatedAt={replyTarget.createdAt}
          returnFocusTarget={replyButton}
        />
      )}
    </>
  );
}

export default CommentReplies;
