import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import CommentThreadLine from "../ui/CommentThreadLine";

interface DeletedCommentCardProps {
  hasThreadLine: boolean;
}

function DeletedCommentCard({ hasThreadLine }: DeletedCommentCardProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <article className="flex gap-3">
      <div className="flex flex-col items-center">
        <span
          aria-hidden="true"
          className="size-9 shrink-0 rounded-full border border-dashed border-muted-foreground"
        />

        {hasThreadLine && <CommentThreadLine className="mt-1.5" />}
      </div>

      <p
        className={cn(
          "flex min-h-9 items-center text-[15px] text-muted-foreground",
          hasThreadLine && "mb-4",
        )}
      >
        {t("comment/thread.card.deleted")}
      </p>
    </article>
  );
}

export default DeletedCommentCard;
