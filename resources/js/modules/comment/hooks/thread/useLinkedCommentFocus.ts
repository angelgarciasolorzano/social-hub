import type { RefObject } from "react";
import { useEffect, useEffectEvent, useRef } from "react";

interface UseLinkedCommentFocusOptions {
  hasLoaded: boolean;
  isRestored: boolean;
}

/**
 * Take the view and the focus to the comment of the link, and again when its replies load, because they move it.
 * The second time it only moves if the person has not gone anywhere else, and a thread restored from the history never does.
 *
 * @returns The ref for the row of the linked comment. Without a row, nothing happens.
 */
export function useLinkedCommentFocus(
  options: UseLinkedCommentFocusOptions,
): RefObject<HTMLDivElement | null> {
  const { hasLoaded, isRestored } = options;

  const linkedRowRef = useRef<HTMLDivElement | null>(null);

  const showLinkedRow = useEffectEvent(() => {
    const linkedRow = linkedRowRef.current;

    if (isRestored) return;
    if (linkedRow === null || (hasLoaded && document.activeElement !== linkedRow)) return;

    linkedRow.focus({ preventScroll: true });
    linkedRow.scrollIntoView({ block: "center" });
  });

  useEffect(() => {
    showLinkedRow();
  }, [hasLoaded]);

  return linkedRowRef;
}
