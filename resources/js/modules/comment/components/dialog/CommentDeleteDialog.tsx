import type { JSX, RefObject, SubmitEvent } from "react";
import { useRef, useState } from "react";

import { useForm } from "@inertiajs/react";

import { LuTrash2 } from "react-icons/lu";

import { destroy as destroyComment } from "@/shared/wayfinder/actions/App/Modules/Comment/Controllers/CommentController";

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

import type { DeletedComment } from "../../types/comment";

interface CommentDeleteDialogProps {
  commentId: number;
  onDeleted: (deletedComment: DeletedComment) => void;
  onOpenChange: (open: boolean) => void;
  open: boolean;
  returnFocusRef?: RefObject<HTMLButtonElement | null>;
}

function CommentDeleteDialog(props: CommentDeleteDialogProps): JSX.Element {
  const { onDeleted, open, returnFocusRef, ...bodyProps } = props;

  const nearbyElements = useRef<HTMLElement[]>([]);

  const handleDeleted = (deletedComment: DeletedComment) => {
    nearbyElements.current = findNearbyElements(returnFocusRef?.current ?? null);

    onDeleted(deletedComment);
  };

  return (
    <Dialog onOpenChange={bodyProps.onOpenChange} open={open}>
      <DialogContent
        className="flex flex-col"
        onCloseAutoFocus={(event) => {
          const focusTarget =
            returnFocusRef?.current ??
            nearbyElements.current.find((nearbyElement) => nearbyElement.isConnected);

          if (!focusTarget) return;

          event.preventDefault();
          focusTarget.focus({ preventScroll: true });
        }}
      >
        <CommentDeleteDialogBody {...bodyProps} onDeleted={handleDeleted} />
      </DialogContent>
    </Dialog>
  );
}

/**
 * The places that can take the focus when the deleted comment takes its button with it, the closest first:
 * its own row, the next one, the previous one, the row of its thread and the whole list.
 */
function findNearbyElements(menuButton: HTMLButtonElement | null): HTMLElement[] {
  const commentRow = menuButton?.closest<HTMLElement>("li") ?? null;

  return [
    commentRow,
    commentRow?.nextElementSibling,
    commentRow?.previousElementSibling,
    commentRow?.parentElement?.closest("li"),
    commentRow?.closest("section"),
  ].filter((nearbyElement) => nearbyElement instanceof HTMLElement);
}

type CommentDeleteDialogBodyProps = Omit<CommentDeleteDialogProps, "open" | "returnFocusRef">;

/**
 * Mounted only while the dialog is open, so a failed attempt never leaves its error for the next opening.
 */
function CommentDeleteDialogBody({
  commentId,
  onDeleted,
  onOpenChange,
}: CommentDeleteDialogBodyProps): JSX.Element {
  const { t } = useTranslation();
  const { processing, submit } = useForm({});

  const [serverError, setServerError] = useState<null | string>(null);

  const formId = `comment-delete-form-${String(commentId)}`;

  const handleSubmit = (event: SubmitEvent<HTMLFormElement>): void => {
    event.preventDefault();

    if (processing) return;

    setServerError(null);

    submit(destroyComment(commentId), {
      onHttpException: (response) => {
        setServerError(
          response.status === 429
            ? t("comment/thread.errors.delete_throttled")
            : t("comment/thread.errors.delete_failed"),
        );

        return false;
      },
      onNetworkError: () => {
        setServerError(t("comment/thread.errors.network"));

        return false;
      },
      onSuccess: (page) => {
        const deletedComment = page.flash["deletedComment"] as DeletedComment | undefined;

        onOpenChange(false);
        onDeleted(deletedComment ?? { id: commentId, permanently: true });
      },
      only: ["post"],
      preserveScroll: true,
      preserveState: true,
    });
  };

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
        <InputError message={serverError ?? undefined} role="alert" />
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
