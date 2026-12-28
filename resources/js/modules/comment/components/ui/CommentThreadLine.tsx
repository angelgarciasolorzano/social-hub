import type { JSX } from "react";

import { cn } from "@/shared/lib/utils";

interface CommentThreadLineProps {
  className?: string;
}

function CommentThreadLine({ className }: CommentThreadLineProps): JSX.Element {
  return (
    <span
      aria-hidden="true"
      className={cn("w-0.5 flex-1 rounded-full bg-muted-foreground/30", className)}
    />
  );
}

export default CommentThreadLine;
