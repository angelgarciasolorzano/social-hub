import type { JSX, ReactNode, RefObject } from "react";

import { cn } from "@/shared/lib/utils";

interface CommentRowProps {
  children: ReactNode;
  isLinked: boolean;
  linkedRowRef: RefObject<HTMLDivElement | null>;
}

function CommentRow(props: CommentRowProps): JSX.Element {
  const { children, isLinked, linkedRowRef } = props;

  if (!isLinked) return <>{children}</>;

  return (
    <div
      className={cn(
        "-mx-2 -mt-2 rounded-lg bg-primary/7 px-2 pt-2 outline-none",
        "motion-safe:duration-700 motion-safe:animate-in motion-safe:fade-in",
      )}
      ref={linkedRowRef}
      tabIndex={-1}
    >
      {children}
    </div>
  );
}

export default CommentRow;
