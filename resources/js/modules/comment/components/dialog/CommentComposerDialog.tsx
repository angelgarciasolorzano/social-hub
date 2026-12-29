import type { JSX } from "react";

import { usePage } from "@inertiajs/react";

import { LuX } from "react-icons/lu";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogTitle,
} from "@/shared/components/shadcn/ui/dialog";
import { UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useTranslation } from "@/shared/hooks";

import type { SharedData } from "@/shared/types";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { commentComposerTexts } from "../../data/commentComposerTexts";
import { useCommentComposer } from "../../hooks/forms/useCommentComposer";
import type { CommentAuthor } from "../../types/comment";
import type { NewCommentComposerProps, ReplyComposerProps } from "../../types/commentComposer";
import CommentComposerActions from "../forms/CommentComposerActions";
import CommentField from "../forms/CommentField";
import CommentThreadLine from "../ui/CommentThreadLine";
import QuotedMessage from "./QuotedMessage";

interface CommentComposerDialogProps {
  composer: NewCommentComposerProps | ReplyComposerProps;
  isOpen: boolean;
  onClose: (content: string) => void;
  quotedAuthor: CommentAuthor | null;
  quotedContent: string;
  quotedCreatedAt: string;
  returnFocusTarget: HTMLButtonElement | null;
}

function CommentComposerDialog(props: CommentComposerDialogProps): JSX.Element {
  const {
    composer,
    isOpen,
    onClose,
    quotedAuthor,
    quotedContent,
    quotedCreatedAt,
    returnFocusTarget,
  } = props;

  const { t } = useTranslation();
  const { auth } = usePage<SharedData>().props;

  const {
    canSubmit,
    changeContent,
    content,
    contentLength,
    errorMessage,
    handleKeyDown,
    handleSubmit,
    processing,
    textareaRef,
  } = useCommentComposer(composer);

  const texts = commentComposerTexts[composer.kind];
  const authorName = quotedAuthor?.name ?? t("comment/thread.card.deleted_author");
  const fieldId = `comment-dialog-${composer.kind}`;
  const counterId = `${fieldId}-count`;

  const focusField = (event: Event) => {
    const textarea = textareaRef.current;

    if (textarea === null) return;

    event.preventDefault();
    textarea.focus();
    textarea.setSelectionRange(textarea.value.length, textarea.value.length);
  };

  const returnFocus = (event: Event) => {
    event.preventDefault();
    returnFocusTarget?.focus({ preventScroll: true });
  };

  return (
    <Dialog
      onOpenChange={(nextOpen) => {
        if (!nextOpen && !processing) onClose(content);
      }}
      open={isOpen}
    >
      <DialogContent
        className="flex flex-col gap-0 overflow-hidden p-0 max-sm:inset-0 max-sm:h-dvh max-sm:max-w-none max-sm:translate-0 max-sm:rounded-none max-sm:border-0 sm:top-[8vh] sm:max-h-[84vh] sm:max-w-xl sm:translate-y-0 sm:rounded-2xl"
        onCloseAutoFocus={returnFocus}
        onEscapeKeyDown={(event) => {
          if (event.isComposing) event.preventDefault();
        }}
        onOpenAutoFocus={focusField}
        showCloseButton={false}
      >
        <div className="flex items-center gap-2 px-3 py-2.5">
          <DialogClose asChild>
            <Button
              aria-label={t("comment/thread.composer.close")}
              className="cursor-pointer rounded-full"
              disabled={processing}
              size="icon"
              type="button"
              variant="ghost"
            >
              <LuX aria-hidden="true" className="size-5" />
            </Button>
          </DialogClose>

          <DialogTitle className="text-base">{t(texts.submit)}</DialogTitle>
        </div>

        <form className="flex min-h-0 flex-1 flex-col" onSubmit={handleSubmit}>
          <div className="min-h-0 flex-1 overflow-y-auto px-4 pb-3 sm:px-5">
            <div className="flex gap-3">
              <div className="flex flex-col items-center">
                <UserProfilePicture className="size-10" user={quotedAuthor} />

                <CommentThreadLine className="my-1" />
              </div>

              <div className="min-w-0 flex-1 pb-4">
                <QuotedMessage
                  authorName={authorName}
                  content={quotedContent}
                  createdAt={quotedCreatedAt}
                />

                <DialogDescription className="mt-2">
                  {t("comment/thread.card.replying_to")}{" "}
                  <span className="font-medium text-foreground">{authorName}</span>
                </DialogDescription>
              </div>
            </div>

            <div className="flex gap-3">
              <UserProfilePicture className="size-10" user={auth.user} />

              <CommentField
                className="min-h-24 text-lg md:text-lg"
                content={content}
                counterId={counterId}
                errorId={`${fieldId}-error`}
                errorMessage={errorMessage}
                isOverLimit={contentLength > COMMENT_CONTENT_MAX_LENGTH}
                label={t(texts.label, { name: authorName })}
                onContentChange={changeContent}
                onKeyDown={handleKeyDown}
                placeholder={t(texts.placeholder)}
                processing={processing}
                textareaRef={textareaRef}
              />
            </div>
          </div>

          <CommentComposerActions
            canSubmit={canSubmit}
            className="border-t px-4 py-3 sm:px-5"
            contentLength={contentLength}
            counterId={counterId}
            kind={composer.kind}
            processing={processing}
          />
        </form>
      </DialogContent>
    </Dialog>
  );
}

export default CommentComposerDialog;
