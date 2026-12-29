import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import CommentThreadLine from "../ui/CommentThreadLine";

interface DeletedCommentCardProps {
  hasThreadLine: boolean;
  isReply: boolean;
}

function DeletedCommentCard({ hasThreadLine, isReply }: DeletedCommentCardProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <article className="flex gap-3">
      <div className="flex flex-col items-center">
        <span
          aria-hidden="true"
          className={cn(
            "shrink-0 rounded-full border border-dashed border-muted-foreground",
            isReply ? "size-8" : "size-9",
          )}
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
