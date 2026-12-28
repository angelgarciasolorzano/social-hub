import type { JSX } from "react";

import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";

import { useTranslation } from "@/shared/hooks";

import CommentThreadLine from "../ui/CommentThreadLine";

interface CommentRepliesActionsProps {
  canLoadMore: boolean;
  isLoading: boolean;
  isOpen: boolean;
  onLoadMore: () => void;
  onToggle: () => void;
  repliesCount: number;
}

function CommentRepliesActions(props: CommentRepliesActionsProps): JSX.Element {
  const { canLoadMore, isLoading, isOpen, onLoadMore, onToggle, repliesCount } = props;

  const { t, tChoice } = useTranslation();

  return (
    <div className="flex gap-3">
      <span className="flex h-5 w-9 shrink-0 flex-col items-center">
        <CommentThreadLine />
      </span>

      <div className="flex flex-wrap gap-x-4">
        {canLoadMore && (
          <Button
            aria-disabled={isLoading}
            className="cursor-pointer px-0"
            onClick={onLoadMore}
            type="button"
            variant="link"
          >
            {isLoading && <Spinner />}
            {isLoading
              ? t("comment/thread.replies.loading_more")
              : t("comment/thread.replies.show_more")}
          </Button>
        )}

        <Button
          aria-expanded={isOpen}
          className="cursor-pointer px-0"
          onClick={onToggle}
          type="button"
          variant="link"
        >
          {isOpen
            ? t("comment/thread.replies.hide")
            : tChoice("comment/thread.replies.show", repliesCount, { count: repliesCount })}
        </Button>
      </div>
    </div>
  );
}

export default CommentRepliesActions;
