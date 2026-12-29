import type { JSX } from "react";

import { cn } from "@/shared/lib/utils";

interface CommentThreadCurveProps {
  className?: string;
}

function CommentThreadCurve({ className }: CommentThreadCurveProps): JSX.Element {
  return (
    <span
      aria-hidden="true"
      className={cn(
        "pointer-events-none absolute top-0 left-4.25 h-4.25 w-7 rounded-bl-xl border-b-2 border-l-2 border-muted-foreground/30",
        className,
      )}
    />
  );
}

export default CommentThreadCurve;
