import type { JSX, ReactNode } from "react";
import { useRef, useState } from "react";

import { LuReply } from "react-icons/lu";

import { Button } from "@/shared/components/shadcn/ui/button";
import { UserProfileLink, UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useDateTime, useTranslation } from "@/shared/hooks";

import type { Comment, DeletedComment } from "../types/comment";
import CommentCardMenu from "./CommentCardMenu";
import CommentLikeButton from "./CommentLikeButton";
import CommentComposer from "./forms/CommentComposer";

interface CommentCardProps {
  children?: ReactNode;
  comment: Comment;
  isReply?: boolean;
  onDeleted: (deletedComment: DeletedComment) => void;
  onReply: (replyButton: HTMLButtonElement) => void;
  onUpdated: (content: string) => void;
  postId: number;
}

function CommentCard(props: CommentCardProps): JSX.Element {
  const { children, comment } = props;

  if (comment.isDeleted || comment.content === null) {
    return <DeletedCommentCard>{children}</DeletedCommentCard>;
  }

  return <LiveCommentCard {...props} content={comment.content} />;
}

interface LiveCommentCardProps extends CommentCardProps {
  content: string;
}

function LiveCommentCard(props: LiveCommentCardProps): JSX.Element {
  const {
    children,
    comment,
    content,
    isReply = false,
    onDeleted,
    onReply,
    onUpdated,
    postId,
  } = props;

  const { t } = useTranslation();
  const { formatLongDate, fromNow } = useDateTime();

  const [isEditing, setIsEditing] = useState<boolean>(false);

  const menuButtonRef = useRef<HTMLButtonElement | null>(null);

  const deletedAuthor = t("comment/thread.card.deleted_author");
  const authorName = comment.user?.name ?? deletedAuthor;

  const closeEditor = () => {
    setIsEditing(false);
    menuButtonRef.current?.focus();
  };

  return (
    <article className="flex gap-3">
      <UserProfilePicture className={isReply ? "size-7" : "size-9"} user={comment.user} />

      <div className="min-w-0 flex-1">
        <header className="flex min-h-8 items-center gap-2">
          <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-1.5 text-[15px]">
            <UserProfileLink deletedUserLabel={deletedAuthor} user={comment.user} />

            <span aria-hidden="true" className="hidden text-sm text-muted-foreground sm:inline">
              ·
            </span>

            <span className="text-sm text-muted-foreground">
              <time dateTime={comment.createdAt} title={formatLongDate(comment.createdAt)}>
                {fromNow(comment.createdAt)}
              </time>

              {comment.editedAt !== null && (
                <>
                  <span aria-hidden="true" className="mx-1">
                    ·
                  </span>

                  <span
                    title={t("comment/thread.card.edited_at", {
                      date: formatLongDate(comment.editedAt),
                    })}
                  >
                    {t("comment/thread.card.edited")}
                  </span>
                </>
              )}
            </span>
          </div>

          <CommentCardMenu
            authorName={authorName}
            comment={comment}
            menuButtonRef={menuButtonRef}
            onDeleted={onDeleted}
            onEdit={() => {
              setIsEditing(true);
            }}
            postId={postId}
          />
        </header>

        {isEditing ? (
          <div className="py-1">
            <CommentComposer
              commentId={comment.id}
              initialContent={content}
              kind="edit"
              onCancel={closeEditor}
              onUpdated={(updatedContent) => {
                onUpdated(updatedContent);
                closeEditor();
              }}
            />
          </div>
        ) : (
          <>
            {comment.repliedTo && (
              <p className="text-sm text-muted-foreground">
                {t("comment/thread.card.replying_to")}{" "}
                <UserProfileLink
                  className="font-medium text-foreground"
                  deletedUserLabel={deletedAuthor}
                  user={comment.repliedTo}
                />
              </p>
            )}

            <p className="text-[15px] leading-normal wrap-anywhere whitespace-pre-line">
              {content}
            </p>

            <footer className="-ml-2.5 flex flex-wrap items-center gap-1">
              <CommentLikeButton commentId={comment.id} initialLikesInfo={comment.likesInfo} />

              <Button
                aria-label={t("comment/thread.card.reply_label", { name: authorName })}
                className="cursor-pointer gap-1.5 px-2.5 text-muted-foreground"
                onClick={(event) => {
                  onReply(event.currentTarget);
                }}
                type="button"
                variant="ghost"
              >
                <LuReply aria-hidden="true" />
                {t("comment/thread.card.reply")}
              </Button>
            </footer>
          </>
        )}

        {children}
      </div>
    </article>
  );
}

interface DeletedCommentCardProps {
  children?: ReactNode;
}

function DeletedCommentCard({ children }: DeletedCommentCardProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <article className="space-y-1">
      <p className="rounded-lg bg-muted/50 px-3 py-2 text-sm text-muted-foreground italic">
        {t("comment/thread.card.deleted")}
      </p>

      {children}
    </article>
  );
}

export default CommentCard;
