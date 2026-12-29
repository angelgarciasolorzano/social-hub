import type { Dispatch, JSX, SetStateAction } from "react";

import { MdOutlinePostAdd } from "react-icons/md";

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

import { useDialogFocusRestoration, useTranslation } from "@/shared/hooks";

import { usePostForm } from "../../hooks/usePostForm";
import PostForm from "../forms/PostForm";

interface PostDialogProps {
  open: boolean;
  setOpen: Dispatch<SetStateAction<boolean>>;
}

function PostDialog({ open, setOpen }: PostDialogProps): JSX.Element {
  const { t } = useTranslation();

  const { onCloseAutoFocus, onOpenAutoFocus } = useDialogFocusRestoration();

  const { clearNetworkError, form, handleSubmit, networkError } = usePostForm({
    onPublished: () => {
      setOpen(false);
    },
  });

  return (
    <Dialog
      onOpenChange={(nextOpen) => {
        if (form.processing && !nextOpen) {
          return;
        }

        clearNetworkError();
        setOpen(nextOpen);
      }}
      open={open}
    >
      <DialogContent
        className="sm:max-w-2xl"
        onCloseAutoFocus={onCloseAutoFocus}
        onOpenAutoFocus={onOpenAutoFocus}
      >
        <DialogHeader>
          <DialogTitle asChild>
            <div className="flex items-center gap-2">
              <MdOutlinePostAdd
                aria-hidden="true"
                className="h-5 w-5 text-gray-600 dark:text-gray-400"
              />
              {t("post/form.dialog.title")}
            </div>
          </DialogTitle>

          <DialogDescription>{t("post/form.dialog.description")}</DialogDescription>

          <Separator />
        </DialogHeader>

        <div className="-mx-4 max-h-[70vh] overflow-y-auto px-4">
          <PostForm form={form} onSubmit={handleSubmit} />
        </div>

        <InputError message={networkError} role="alert" />

        <DialogFooter>
          <DialogClose asChild>
            <Button
              type="button"
              className="cursor-pointer"
              disabled={form.processing}
              variant="outline"
            >
              {t("post/form.dialog.cancel")}
            </Button>
          </DialogClose>

          <Button
            type="submit"
            className="cursor-pointer"
            disabled={form.processing}
            form="post-form"
          >
            {form.processing ? (
              <>
                <Spinner />
                {t("post/form.dialog.publishing")}
              </>
            ) : (
              t("post/form.dialog.publish")
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

export default PostDialog;
