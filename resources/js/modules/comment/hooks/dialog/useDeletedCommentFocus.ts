import type { RefObject } from "react";
import { useRef } from "react";

interface UseDeletedCommentFocusReturn {
  handleCloseAutoFocus: (event: Event) => void;
  rememberNearbyElements: () => void;
}

/**
 * Give the focus back when the delete dialog closes: to the button that opened it or, if the comment took it with it,
 * to the closest element that is still on the page.
 * Call `rememberNearbyElements` before the comment leaves the list, while its row can still be found.
 */
export function useDeletedCommentFocus(
  returnFocusRef: RefObject<HTMLButtonElement | null> | undefined,
): UseDeletedCommentFocusReturn {
  const nearbyElements = useRef<HTMLElement[]>([]);

  const rememberNearbyElements = () => {
    nearbyElements.current = findNearbyElements(returnFocusRef?.current ?? null);
  };

  const handleCloseAutoFocus = (event: Event) => {
    const focusTarget =
      returnFocusRef?.current ??
      nearbyElements.current.find((nearbyElement) => nearbyElement.isConnected);

    if (!focusTarget) return;

    event.preventDefault();
    focusTarget.focus({ preventScroll: true });
  };

  return { handleCloseAutoFocus, rememberNearbyElements };
}

/**
 * The places that can take the focus when the deleted comment takes its button with it, the closest first:
 * its own row, the next one, the previous one, the row of its thread and the whole list.
 */
function findNearbyElements(menuButton: HTMLButtonElement | null): HTMLElement[] {
  const commentRow = menuButton?.closest<HTMLElement>("li") ?? null;

  return [
    commentRow,
    commentRow?.nextElementSibling,
    commentRow?.previousElementSibling,
    commentRow?.parentElement?.closest("li"),
    commentRow?.closest("section"),
  ].filter((nearbyElement) => nearbyElement instanceof HTMLElement);
}
