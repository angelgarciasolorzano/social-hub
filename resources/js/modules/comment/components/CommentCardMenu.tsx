import type { JSX, RefObject } from "react";
import { useRef } from "react";

import { LuEllipsis, LuLink, LuPencil, LuTrash2 } from "react-icons/lu";

import { toast } from "sonner";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/shared/components/shadcn/ui/dropdown-menu";

import { useClipboard, useDialog, useTranslation } from "@/shared/hooks";

import type { Comment, DeletedComment } from "../types/comment";
import CommentDeleteDialog from "./dialog/CommentDeleteDialog";

interface CommentCardMenuProps {
  authorName: string;
  comment: Comment;
  menuButtonRef: RefObject<HTMLButtonElement | null>;
  onDeleted: (deletedComment: DeletedComment) => void;
  onEdit: () => void;
  postId: number;
}

function CommentCardMenu(props: CommentCardMenuProps): JSX.Element {
  const { authorName, comment, menuButtonRef, onDeleted, onEdit, postId } = props;

  const { t } = useTranslation();
  const [, copyToClipboard] = useClipboard();
  const { open: isDeleteDialogOpen, setOpen: setIsDeleteDialogOpen } = useDialog();

  const actionAfterClose = useRef<"delete" | "edit" | null>(null);

  const copyLink = async () => {
    const { url } = showPost(postId, { query: { comment: comment.id } });
    const isCopied = await copyToClipboard(new URL(url, window.location.origin).href);

    if (isCopied) {
      toast.success(t("comment/thread.menu.link_copied"));
    } else {
      toast.error(t("comment/thread.menu.copy_failed"));
    }
  };

  // The menu keeps the focus until it closes, so the field and the dialog open after that.
  const handleCloseAutoFocus = (event: Event) => {
    const action = actionAfterClose.current;

    actionAfterClose.current = null;

    if (action === null) return;

    event.preventDefault();

    if (action === "edit") {
      onEdit();
    } else {
      setIsDeleteDialogOpen(true);
    }
  };

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            aria-label={t("comment/thread.menu.label", { name: authorName })}
            className="cursor-pointer text-muted-foreground"
            ref={menuButtonRef}
            size="icon-sm"
            type="button"
            variant="ghost"
          >
            <LuEllipsis aria-hidden="true" />
          </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" onCloseAutoFocus={handleCloseAutoFocus}>
          <DropdownMenuItem
            className="cursor-pointer"
            onSelect={() => {
              void copyLink();
            }}
          >
            <LuLink aria-hidden="true" />
            {t("comment/thread.menu.copy_link")}
          </DropdownMenuItem>

          {comment.isMine && (
            <>
              <DropdownMenuItem
                className="cursor-pointer"
                onSelect={() => {
                  actionAfterClose.current = "edit";
                }}
              >
                <LuPencil aria-hidden="true" />
                {t("comment/thread.menu.edit")}
              </DropdownMenuItem>

              <DropdownMenuItem
                className="cursor-pointer"
                onSelect={() => {
                  actionAfterClose.current = "delete";
                }}
                variant="destructive"
              >
                <LuTrash2 aria-hidden="true" />
                {t("comment/thread.menu.delete")}
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>

      {comment.isMine && (
        <CommentDeleteDialog
          commentId={comment.id}
          onDeleted={onDeleted}
          onOpenChange={setIsDeleteDialogOpen}
          open={isDeleteDialogOpen}
          returnFocusRef={menuButtonRef}
        />
      )}
    </>
  );
}

export default CommentCardMenu;
