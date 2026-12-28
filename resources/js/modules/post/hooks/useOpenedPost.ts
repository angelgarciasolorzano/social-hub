import type { MouseEvent } from "react";
import { useEffect } from "react";

import { router } from "@inertiajs/react";

import { useHistoryState } from "@/shared/hooks";

export const OPENED_POST_KEY = "opened-post";

interface UseOpenedPostReturn {
  goBack: (event: MouseEvent) => void;
}

/**
 * Save the post that a card opens: in the history entry of the list, for `useRefreshOpenedPost`,
 * and in the tab, so the page of the post knows that the list is right behind it.
 */
export function rememberOpenedPost(postId: number): void {
  router.remember(postId, OPENED_POST_KEY);
  sessionStorage.setItem(OPENED_POST_KEY, String(postId));
}

/**
 * Send the back link of the post page to the list the post was opened from, with its scroll position.
 * The link keeps its own address when the post was opened from another place, such as a notification or a new tab.
 *
 * @returns `goBack`, the click handler of that link.
 */
export function useOpenedPost(postId: number): UseOpenedPostReturn {
  const { value: isOpenedFromList } = useHistoryState<boolean>(
    "post-opened-from-list",
    sessionStorage.getItem(OPENED_POST_KEY) === String(postId),
    (isOpened) => isOpened,
  );

  useEffect(
    () =>
      router.on("before", (event) => {
        const { async: isAsync, method, only, prefetch: isPrefetch } = event.detail.visit;

        if (method === "get" && only.length === 0 && !isAsync && !isPrefetch) {
          sessionStorage.removeItem(OPENED_POST_KEY);
        }
      }),
    [],
  );

  const goBack = (event: MouseEvent) => {
    const isPlainClick = !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;

    if (!isOpenedFromList || !isPlainClick || window.history.length < 2) return;

    event.preventDefault();
    window.history.back();
  };

  return { goBack };
}
