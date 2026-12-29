import { useEffect } from "react";

import { router } from "@inertiajs/react";

import type { Post } from "../types/post";
import { OPENED_POST_KEY } from "./useOpenedPost";

/**
 * When the person comes back to a list with the history, ask for the post they opened from it and replace only that one,
 * so its likes and comments are up to date. A post that is gone, or that they may no longer see, leaves the list;
 * if the request fails, the list stays as it was. Without an opened post there is no request.
 */
export function useRefreshOpenedPost(): void {
  useEffect(() => {
    const openedPostId = router.restore<null | number>(OPENED_POST_KEY) ?? null;

    if (openedPostId === null) return;

    router.remember(null, OPENED_POST_KEY);

    let refreshedPost: null | Post | undefined;

    router.reload({
      data: { refreshed_post: openedPostId },
      only: ["refreshedPost"],
      preserveUrl: true,
      replace: true,
      onHttpException: () => false,
      onNetworkError: () => false,
      onSuccess: (page) => {
        refreshedPost = page.props["refreshedPost"] as null | Post | undefined;
      },
      onFinish: () => {
        if (refreshedPost !== undefined) replacePost(openedPostId, refreshedPost);
      },
    });
  }, []);
}

function replacePost(postId: number, refreshedPost: null | Post): void {
  router.replaceProp("posts.data", (currentPosts: unknown) =>
    (currentPosts as Post[]).flatMap((post) => {
      if (post.id !== postId) return [post];

      return refreshedPost === null ? [] : [refreshedPost];
    }),
  );
}
