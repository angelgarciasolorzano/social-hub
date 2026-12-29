import type { JSX, ReactNode } from "react";
import { useId, useState } from "react";

import { InfiniteScroll } from "@inertiajs/react";

import { useTranslation } from "@/shared/hooks";

import { NEXT_PAGE_BUFFER, SORTING_SKELETON_COUNT } from "../../constants/commentThread";
import { useCommentDrafts } from "../../hooks/thread/useCommentDrafts";
import { useCommentSort } from "../../hooks/thread/useCommentSort";
import { usePostComments } from "../../hooks/thread/usePostComments";
import type { Comment, CommentedPost } from "../../types/comment";
import CommentComposerDialog from "../dialog/CommentComposerDialog";
import CommentComposer from "../forms/CommentComposer";
import CommentSkeletonList from "../skeleton/CommentSkeletonList";
import CommentSortSelect from "../ui/CommentSortSelect";
import CommentEmptyState from "./CommentEmptyState";
import CommentListEnd from "./CommentListEnd";
import CommentReplies from "./CommentReplies";
import LinkedComment from "./LinkedComment";
import MissingLinkedComment from "./MissingLinkedComment";

const NEXT_PAGE_REQUEST_OPTIONS = {
  onHttpException: () => false,
  onNetworkError: () => false,
};

interface CommentThreadProps {
  post: CommentedPost;
  renderPostActions: (openCommentDialog: (commentButton: HTMLButtonElement) => void) => ReactNode;
}

function CommentThread({ post, renderPostActions }: CommentThreadProps): JSX.Element {
  const { id: postId } = post;

  const { t } = useTranslation();

  const {
    addComment,
    changeRepliesCount,
    comments,
    commentSort,
    hasMoreComments,
    isLinkedCommentMissing,
    linkedComment,
    linkedCommentParam,
    removeComment,
    updateCommentContent,
  } = usePostComments();

  const { changeSort, isSorting, selectedSort } = useCommentSort({
    commentSort,
    linkedCommentParam: linkedComment === null ? null : linkedCommentParam,
    postId,
  });

  const replyDrafts = useCommentDrafts();

  const [isDialogOpen, setIsDialogOpen] = useState<boolean>(false);

  const [commentButton, setCommentButton] = useState<HTMLButtonElement | null>(null);

  const titleId = useId();

  const isEmpty = comments.length === 0 && !hasMoreComments && linkedComment === null;
  const canSort = comments.length > 1 || hasMoreComments;

  const openCommentDialog = (openingButton: HTMLButtonElement) => {
    setCommentButton(openingButton);
    setIsDialogOpen(true);
  };

  const closeCommentDialog = () => {
    setIsDialogOpen(false);
  };

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-x-3 border-y px-2 py-0.5 pr-4 sm:px-3 sm:pr-5">
        {renderPostActions(openCommentDialog)}

        {canSort && (
          <CommentSortSelect
            commentSort={selectedSort}
            isSorting={isSorting}
            onSortChange={changeSort}
          />
        )}
      </div>

      <CommentComposerDialog
        composer={{
          kind: "comment",
          onPublished: (comment) => {
            addComment(comment);
            closeCommentDialog();
          },
          postId,
        }}
        isOpen={isDialogOpen}
        onClose={closeCommentDialog}
        quotedAuthor={post.user}
        quotedContent={post.content}
        quotedCreatedAt={post.createdAt}
        returnFocusTarget={commentButton}
      />

      <section aria-labelledby={titleId} className="outline-none" tabIndex={-1}>
        <h2 className="sr-only" id={titleId}>
          {t("comment/thread.list.title")}
        </h2>

        <div className="border-b px-4 py-3.5 sm:px-5">
          <CommentComposer kind="comment" onPublished={addComment} postId={postId} />
        </div>

        {isLinkedCommentMissing && <MissingLinkedComment />}

        {linkedComment !== null && (
          <LinkedComment
            key={linkedCommentParam}
            linkedComment={linkedComment}
            onDeleted={removeComment}
            onRepliesCountChange={changeRepliesCount}
            onUpdated={updateCommentContent}
            postId={postId}
            replyDrafts={replyDrafts}
          />
        )}

        {isSorting && (
          <CommentSkeletonList
            className="px-4 py-3.5 sm:px-5"
            commentSkeletonCount={SORTING_SKELETON_COUNT}
            label={t("comment/thread.list.loading")}
          />
        )}

        {isEmpty && <CommentEmptyState />}

        {!isEmpty && !isSorting && (
          <InfiniteScroll
            as="ul"
            buffer={NEXT_PAGE_BUFFER}
            className="divide-y"
            data="comments"
            next={({ failed, fetch, hasMore, loading }) => (
              <CommentListEnd
                hasFailed={failed}
                hasMoreComments={hasMore}
                isLoading={loading}
                onRetry={fetch}
              />
            )}
            onlyNext
            params={NEXT_PAGE_REQUEST_OPTIONS}
            preserveUrl
          >
            {comments.map((comment: Comment) => (
              <li className="px-4 pt-3.5 pb-2 outline-none sm:px-5" key={comment.id} tabIndex={-1}>
                <CommentReplies
                  comment={comment}
                  onDeleted={removeComment}
                  onRepliesCountChange={(delta) => {
                    changeRepliesCount(comment.id, delta);
                  }}
                  onUpdated={(content) => {
                    updateCommentContent(comment.id, content);
                  }}
                  postId={postId}
                  replyDrafts={replyDrafts}
                />
              </li>
            ))}
          </InfiniteScroll>
        )}
      </section>
    </>
  );
}

export default CommentThread;
