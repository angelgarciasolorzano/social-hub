import type { JSX } from "react";

import { Skeleton } from "@/shared/components/shadcn/ui/skeleton";

import { cn } from "@/shared/lib/utils";

interface CommentSkeletonListProps {
  className?: string;
  commentSkeletonCount: number;
  label: string;
}

function CommentSkeletonList(props: CommentSkeletonListProps): JSX.Element {
  const { className, commentSkeletonCount, label } = props;

  return (
    <div aria-busy="true" className={cn("flex flex-col gap-4", className)} role="status">
      <span className="sr-only">{label}</span>

      {Array.from({ length: commentSkeletonCount }, (_, skeletonPosition) => (
        <div className="flex flex-col gap-3 p-2" key={skeletonPosition}>
          <div className="flex items-center gap-2">
            <Skeleton className="size-8 rounded-full" />

            <div className="flex flex-col gap-1.5">
              <Skeleton className="h-3 w-28" />
              <Skeleton className="h-2.5 w-20" />
            </div>
          </div>

          <Skeleton className="h-3 w-full" />
          <Skeleton className="h-3 w-2/3" />
        </div>
      ))}
    </div>
  );
}

export default CommentSkeletonList;
