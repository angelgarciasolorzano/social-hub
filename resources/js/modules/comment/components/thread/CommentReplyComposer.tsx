import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

import type { Comment } from "../../types/comment";
import CommentComposer from "../forms/CommentComposer";
import CommentThreadLine from "../ui/CommentThreadLine";

interface CommentReplyComposerProps {
  hasThreadLine: boolean;
  onCancel: () => void;
  onPublished: (reply: Comment) => void;
  target: Comment;
}

function CommentReplyComposer(props: CommentReplyComposerProps): JSX.Element {
  const { hasThreadLine, onCancel, onPublished, target } = props;

  const { t } = useTranslation();

  return (
    <div className="relative pb-3">
      {hasThreadLine && (
        <span className="absolute inset-y-0 top-10.5 left-0 flex w-9 flex-col items-center">
          <CommentThreadLine />
        </span>
      )}

      <CommentComposer
        key={target.id}
        authorName={target.user?.name ?? t("comment/thread.card.deleted_author")}
        commentId={target.id}
        kind="reply"
        onCancel={onCancel}
        onPublished={onPublished}
      />
    </div>
  );
}

export default CommentReplyComposer;
