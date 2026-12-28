import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import { NEXT_PAGE_SKELETON_COUNT } from "../../constants/commentThread";
import CommentSkeletonList from "../skeleton/CommentSkeletonList";
import CommentLoadError from "../ui/CommentLoadError";

interface CommentListEndProps {
  hasFailed: boolean;
  hasMoreComments: boolean;
  isLoading: boolean;
  onRetry: () => void;
}

function CommentListEnd(props: CommentListEndProps): JSX.Element | null {
  const { hasFailed, hasMoreComments, isLoading, onRetry } = props;

  const { t } = useTranslation();

  if (isLoading) {
    return (
      <CommentSkeletonList
        className="border-t px-4 py-3.5 sm:px-5"
        commentSkeletonCount={NEXT_PAGE_SKELETON_COUNT}
        label={t("comment/thread.list.loading_more")}
      />
    );
  }

  if (hasFailed) {
    return (
      <div className="border-t px-4 py-3.5 sm:px-5">
        <CommentLoadError message={t("comment/thread.list.load_more_failed")} onRetry={onRetry} />
      </div>
    );
  }

  if (hasMoreComments) return null;

  return (
    <p className="border-t px-5 py-4 text-center text-sm text-muted-foreground">
      {t("comment/thread.list.end")}
    </p>
  );
}

export default CommentListEnd;
