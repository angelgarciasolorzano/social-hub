import type { JSX } from "react";
import { useId } from "react";

import { InfiniteScroll } from "@inertiajs/react";

import { useTranslation } from "@/shared/hooks";

import { useCommentSort } from "../hooks/useCommentSort";
import { usePostComments } from "../hooks/usePostComments";
import type { Comment } from "../types/comment";
import CommentReplies from "./CommentReplies";
import CommentSortSelect from "./CommentSortSelect";
import CommentComposer from "./forms/CommentComposer";
import LinkedComment, { MissingLinkedComment } from "./LinkedComment";
import CommentSkeletonList from "./skeleton/CommentSkeletonList";
import CommentLoadError from "./ui/CommentLoadError";

const NEXT_PAGE_BUFFER = 300;

const NEXT_PAGE_SKELETON_COUNT = 2;

const SORTING_SKELETON_COUNT = 4;

const NEXT_PAGE_REQUEST_OPTIONS = {
  onHttpException: () => false,
  onNetworkError: () => false,
};

interface CommentThreadProps {
  postId: number;
}

function CommentThread({ postId }: CommentThreadProps): JSX.Element {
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

  const titleId = useId();

  const isEmpty = comments.length === 0 && !hasMoreComments && linkedComment === null;
  const canSort = comments.length > 1 || hasMoreComments;

  return (
    <section
      aria-labelledby={titleId}
      className="overflow-hidden rounded-xl border bg-card text-card-foreground outline-none"
      tabIndex={-1}
    >
      <div className="space-y-3 border-b px-4 py-3.5 sm:px-5">
        <div className="flex min-h-8 items-center justify-between gap-3">
          <h2 className="font-semibold" id={titleId}>
            {t("comment/thread.list.title")}
          </h2>

          {canSort && (
            <CommentSortSelect
              commentSort={selectedSort}
              isSorting={isSorting}
              onSortChange={changeSort}
            />
          )}
        </div>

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
        />
      )}

      {isSorting && (
        <CommentSkeletonList
          className="px-4 py-3.5 sm:px-5"
          commentSkeletonCount={SORTING_SKELETON_COUNT}
          label={t("comment/thread.list.loading")}
        />
      )}

      {isEmpty && (
        <div className="px-5 py-10 text-center">
          <p className="font-medium">{t("comment/thread.list.empty_title")}</p>

          <p className="mt-1 text-sm text-muted-foreground">
            {t("comment/thread.list.empty_description")}
          </p>
        </div>
      )}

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
              />
            </li>
          ))}
        </InfiniteScroll>
      )}
    </section>
  );
}

interface CommentListEndProps {
  hasFailed: boolean;
  hasMoreComments: boolean;
  isLoading: boolean;
  onRetry: () => void;
}

function CommentListEnd(props: CommentListEndProps): JSX.Element | null {
  const { hasFailed, hasMoreComments, isLoading, onRetry } = props;

  const { t } = useTranslation();

  if (isLoading) {
    return (
      <CommentSkeletonList
        className="border-t px-4 py-3.5 sm:px-5"
        commentSkeletonCount={NEXT_PAGE_SKELETON_COUNT}
        label={t("comment/thread.list.loading_more")}
      />
    );
  }

  if (hasFailed) {
    return (
      <div className="border-t px-4 py-3.5 sm:px-5">
        <CommentLoadError message={t("comment/thread.list.load_more_failed")} onRetry={onRetry} />
      </div>
    );
  }

  if (hasMoreComments) return null;

  return (
    <p className="border-t px-5 py-4 text-center text-sm text-muted-foreground">
      {t("comment/thread.list.end")}
    </p>
  );
}

export default CommentThread;
