import type { JSX } from "react";
import { useState } from "react";

import { LuLink } from "react-icons/lu";

import { useTranslation } from "@/shared/hooks";

import type { CommentDrafts } from "../../hooks/thread/useCommentDrafts";
import type { DeletedComment, LinkedCommentThread } from "../../types/comment";
import CommentReplies from "./CommentReplies";

interface LinkedCommentProps {
  linkedComment: LinkedCommentThread;
  onDeleted: (deletedComment: DeletedComment) => void;
  onRepliesCountChange: (commentId: number, delta: number) => void;
  onUpdated: (commentId: number, content: string) => void;
  postId: number;
  replyDrafts: CommentDrafts;
}

function LinkedComment(props: LinkedCommentProps): JSX.Element {
  const { linkedComment, onDeleted, onRepliesCountChange, onUpdated, postId, replyDrafts } = props;
  const { comment, reply } = linkedComment;

  const { t } = useTranslation();

  const [linkedId] = useState<number>(reply?.id ?? comment.id);

  return (
    <div className="border-b px-4 pt-3 pb-2 sm:px-5">
      <p className="mb-3 flex items-center gap-1.5 text-sm font-medium text-muted-foreground">
        <LuLink aria-hidden="true" />

        {linkedId === comment.id
          ? t("comment/thread.linked.comment")
          : t("comment/thread.linked.reply")}
      </p>

      <ul>
        <li className="outline-none" tabIndex={-1}>
          <CommentReplies
            comment={comment}
            linkedId={linkedId}
            linkedReply={reply}
            onDeleted={onDeleted}
            onRepliesCountChange={(delta) => {
              onRepliesCountChange(comment.id, delta);
            }}
            onReplyDeleted={onDeleted}
            onReplyUpdated={onUpdated}
            onUpdated={(content) => {
              onUpdated(comment.id, content);
            }}
            postId={postId}
            replyDrafts={replyDrafts}
          />
        </li>
      </ul>
    </div>
  );
}

export default LinkedComment;
