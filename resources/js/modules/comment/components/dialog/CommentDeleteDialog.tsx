import type { JSX, RefObject } from "react";

import { LuTrash2 } from "react-icons/lu";

import { InputError } from "@/shared/components/form";
import { Button } from "@/shared/components/shadcn/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/shadcn/ui/dialog";
import { Separator } from "@/shared/components/shadcn/ui/separator";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";

import { useTranslation } from "@/shared/hooks";

import { useCommentDelete } from "../../hooks/dialog/useCommentDelete";
import { useDeletedCommentFocus } from "../../hooks/dialog/useDeletedCommentFocus";
import type { DeletedComment } from "../../types/comment";

interface CommentDeleteDialogProps {
  commentId: number;
  onDeleted: (deletedComment: DeletedComment) => void;
  onOpenChange: (open: boolean) => void;
  open: boolean;
  returnFocusRef?: RefObject<HTMLButtonElement | null>;
}

function CommentDeleteDialog(props: CommentDeleteDialogProps): JSX.Element {
  const { commentId, onDeleted, onOpenChange, open, returnFocusRef } = props;

  const { handleCloseAutoFocus, rememberNearbyElements } = useDeletedCommentFocus(returnFocusRef);

  const handleDeleted = (deletedComment: DeletedComment) => {
    onOpenChange(false);
    rememberNearbyElements();
    onDeleted(deletedComment);
  };

  return (
    <Dialog onOpenChange={onOpenChange} open={open}>
      <DialogContent className="flex flex-col" onCloseAutoFocus={handleCloseAutoFocus}>
        <CommentDeleteDialogBody commentId={commentId} onDeleted={handleDeleted} />
      </DialogContent>
    </Dialog>
  );
}

type CommentDeleteDialogBodyProps = Pick<CommentDeleteDialogProps, "commentId" | "onDeleted">;

function CommentDeleteDialogBody(props: CommentDeleteDialogBodyProps): JSX.Element {
  const { commentId, onDeleted } = props;

  const { t } = useTranslation();

  const { errorMessage, handleSubmit, processing } = useCommentDelete({ commentId, onDeleted });

  const formId = `comment-delete-form-${String(commentId)}`;

  return (
    <>
      <DialogHeader>
        <DialogTitle asChild>
          <div className="flex items-center gap-2">
            <LuTrash2 aria-hidden="true" className="h-5 w-5 text-destructive" />
            {t("comment/thread.delete_dialog.title")}
          </div>
        </DialogTitle>

        <DialogDescription>{t("comment/thread.delete_dialog.description")}</DialogDescription>

        <Separator />
      </DialogHeader>

      <form id={formId} onSubmit={handleSubmit}>
        <InputError message={errorMessage} role="alert" />
      </form>

      <DialogFooter>
        <DialogClose asChild>
          <Button className="cursor-pointer" disabled={processing} type="button" variant="outline">
            {t("comment/thread.delete_dialog.cancel")}
          </Button>
        </DialogClose>

        <Button
          className="cursor-pointer"
          disabled={processing}
          form={formId}
          type="submit"
          variant="destructive"
        >
          {processing ? (
            <>
              <Spinner />
              {t("comment/thread.delete_dialog.deleting")}
            </>
          ) : (
            t("comment/thread.delete_dialog.confirm")
          )}
        </Button>
      </DialogFooter>
    </>
  );
}

export default CommentDeleteDialog;
