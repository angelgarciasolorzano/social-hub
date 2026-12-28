import { useState } from "react";

import { router } from "@inertiajs/react";

import { toast } from "sonner";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { useTranslation } from "@/shared/hooks";

import type { CommentSort } from "../../types/comment";

const DEFAULT_COMMENT_SORT: CommentSort = "newest";

interface UseCommentSortOptions {
  commentSort: CommentSort;
  linkedCommentParam: null | string;
  postId: number;
}

interface UseCommentSortReturn {
  changeSort: (nextSort: CommentSort) => void;
  isSorting: boolean;
  selectedSort: CommentSort;
}

/**
 * Change the order of the comments and keep it in the URL (`?sort=`), so it survives a reload and can be shared;
 * the default order stays out of it. The new list replaces the loaded pages, and the history gets no new entry.
 *
 * @param options.commentSort        The order of the list on screen.
 * @param options.linkedCommentParam The `?comment=` to keep, or null when no comment is pinned.
 */
export function useCommentSort(options: UseCommentSortOptions): UseCommentSortReturn {
  const { commentSort, linkedCommentParam, postId } = options;

  const { t } = useTranslation();

  const [requestedSort, setRequestedSort] = useState<CommentSort | null>(null);

  const changeSort = (nextSort: CommentSort) => {
    if (requestedSort !== null || nextSort === commentSort) return;

    const showLoadError = () => {
      toast.error(t("comment/thread.list.load_failed"));

      return false;
    };

    router.get(
      showPost.url(postId),
      {
        ...(linkedCommentParam === null ? {} : { comment: linkedCommentParam }),
        ...(nextSort === DEFAULT_COMMENT_SORT ? {} : { sort: nextSort }),
      },
      {
        only: ["comments", "commentSort"],
        preserveScroll: true,
        preserveState: true,
        replace: true,
        reset: ["comments"],
        onHttpException: showLoadError,
        onNetworkError: showLoadError,
        onStart: () => {
          setRequestedSort(nextSort);
        },
        onFinish: () => {
          setRequestedSort(null);
        },
      },
    );
  };

  return {
    changeSort,
    isSorting: requestedSort !== null,
    selectedSort: requestedSort ?? commentSort,
  };
}
