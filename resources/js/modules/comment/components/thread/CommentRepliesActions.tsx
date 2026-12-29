import type { JSX } from "react";

import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";

import { useTranslation } from "@/shared/hooks";

import CommentThreadCurve from "../ui/CommentThreadCurve";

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
    <div className="relative pl-12">
      {!isOpen && <CommentThreadCurve />}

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
