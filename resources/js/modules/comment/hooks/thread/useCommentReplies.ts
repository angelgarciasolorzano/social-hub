import { useRef, useState } from "react";

import { router } from "@inertiajs/react";

import { useHistoryState } from "@/shared/hooks";

import type { Comment, DeletedComment, PaginatedComments } from "../../types/comment";
import {
  addComment,
  asDeleted,
  changeComment,
  mergeReplies,
  withContent,
} from "../../utils/commentList";

interface LoadedReplies {
  hasLoaded: boolean;
  nextCursor: string | null;
  replies: Comment[];
}

interface UseCommentRepliesReturn {
  addReply: (reply: Comment) => void;
  hasFailed: boolean;
  hasLoaded: boolean;
  hasMoreReplies: boolean;
  isLoading: boolean;
  loadMoreReplies: () => void;
  loadReplies: () => void;
  removeReply: (deletedReply: DeletedComment) => void;
  replies: Comment[];
  updateReplyContent: (replyId: number, content: string) => void;
}

const NO_REPLIES: Comment[] = [];

/**
 * Load the replies of a comment of the post page on request, oldest first, and keep them in the component.
 * `loadReplies` reads the first page once; after a failure, calling it or `loadMoreReplies` again retries the same page.
 * A published reply is shown at the end at once, even if there are older ones still to load.
 * The loaded replies are saved in the history entry, so the thread is the same after going to another page and back.
 * The comment is fixed for the lifetime of the component: remount it (key) to change it.
 *
 * @param initialReplies Replies the page already has, shown before the first load, which does not repeat them.
 */
export function useCommentReplies(
  commentId: number,
  initialReplies: Comment[] = NO_REPLIES,
): UseCommentRepliesReturn {
  const { setValue: setLoadedReplies, value: loadedReplies } = useHistoryState<LoadedReplies>(
    `comment-replies-${String(commentId)}`,
    { hasLoaded: false, nextCursor: null, replies: initialReplies },
    (currentReplies) => currentReplies.hasLoaded,
  );

  const [isLoading, setIsLoading] = useState<boolean>(false);
  const [hasFailed, setHasFailed] = useState<boolean>(false);

  const isRequestInFlight = useRef<boolean>(false);

  const { hasLoaded, nextCursor, replies } = loadedReplies;

  const requestPage = (cursor: string | null) => {
    if (isRequestInFlight.current) return;

    isRequestInFlight.current = true;

    let isPageLoaded = false;

    setIsLoading(true);
    setHasFailed(false);

    router.reload({
      data: {
        replies_comment: commentId,
        ...(cursor === null ? {} : { replies_cursor: cursor }),
      },
      only: ["replies"],
      preserveUrl: true,
      replace: true,
      onHttpException: () => false,
      onNetworkError: () => false,
      onSuccess: (page) => {
        const repliesPage = page.props["replies"] as PaginatedComments | undefined;

        if (!repliesPage?.data) return;

        isPageLoaded = true;

        setLoadedReplies((current) => ({
          hasLoaded: true,
          nextCursor: repliesPage.next_cursor,
          replies: mergeReplies(current.replies, repliesPage.data),
        }));
      },
      onFinish: () => {
        isRequestInFlight.current = false;

        setIsLoading(false);
        setHasFailed(!isPageLoaded);
      },
    });
  };

  const loadReplies = () => {
    if (!hasLoaded) requestPage(null);
  };

  const loadMoreReplies = () => {
    if (nextCursor !== null) requestPage(nextCursor);
  };

  const changeReplies = (change: (currentReplies: Comment[]) => Comment[]) => {
    setLoadedReplies((current) => ({ ...current, replies: change(current.replies) }));
  };

  const addReply = (reply: Comment) => {
    changeReplies((currentReplies) => addComment(currentReplies, reply, "end"));
  };

  const updateReplyContent = (replyId: number, content: string) => {
    changeReplies((currentReplies) => changeComment(currentReplies, replyId, withContent(content)));
  };

  const removeReply = (deletedReply: DeletedComment) => {
    changeReplies((currentReplies) =>
      changeComment(currentReplies, deletedReply.id, asDeleted(deletedReply)),
    );
  };

  return {
    addReply,
    hasFailed,
    hasLoaded,
    hasMoreReplies: nextCursor !== null,
    isLoading,
    loadMoreReplies,
    loadReplies,
    removeReply,
    replies,
    updateReplyContent,
  };
}
