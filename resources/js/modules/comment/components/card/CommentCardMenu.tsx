import type { JSX, RefObject } from "react";

import { LuEllipsis, LuLink, LuPencil, LuTrash2 } from "react-icons/lu";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/shared/components/shadcn/ui/dropdown-menu";

import { useTranslation } from "@/shared/hooks";

import { useCommentCardMenu } from "../../hooks/card/useCommentCardMenu";
import type { Comment, DeletedComment } from "../../types/comment";
import CommentDeleteDialog from "../dialog/CommentDeleteDialog";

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

  const {
    copyCommentLink,
    handleCloseAutoFocus,
    isDeleteDialogOpen,
    selectDelete,
    selectEdit,
    setIsDeleteDialogOpen,
  } = useCommentCardMenu({ commentId: comment.id, onEdit, postId });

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
          <DropdownMenuItem className="cursor-pointer" onSelect={copyCommentLink}>
            <LuLink aria-hidden="true" />
            {t("comment/thread.menu.copy_link")}
          </DropdownMenuItem>

          {comment.isMine && (
            <>
              <DropdownMenuItem className="cursor-pointer" onSelect={selectEdit}>
                <LuPencil aria-hidden="true" />
                {t("comment/thread.menu.edit")}
              </DropdownMenuItem>

              <DropdownMenuItem
                className="cursor-pointer"
                onSelect={selectDelete}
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
