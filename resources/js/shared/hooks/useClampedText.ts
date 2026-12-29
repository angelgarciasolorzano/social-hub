import type { RefObject } from "react";
import { useLayoutEffect, useRef, useState } from "react";

interface UseClampedTextReturn {
  isClamped: boolean;
  textRef: RefObject<HTMLParagraphElement | null>;
}

/**
 * Know whether a text with a limit of lines (`line-clamp-*`) is cut. It is measured again when its size changes.
 *
 * @param content The text of the element with `textRef`.
 */
export function useClampedText(content: string): UseClampedTextReturn {
  const [isClamped, setIsClamped] = useState<boolean>(false);

  const textRef = useRef<HTMLParagraphElement | null>(null);

  useLayoutEffect(() => {
    const text = textRef.current;

    if (text === null) return;

    const measure = () => {
      setIsClamped(text.scrollHeight > text.clientHeight + 1);
    };

    measure();

    const resizeObserver = new ResizeObserver(measure);

    resizeObserver.observe(text);

    return () => {
      resizeObserver.disconnect();
    };
  }, [content]);

  return { isClamped, textRef };
}
