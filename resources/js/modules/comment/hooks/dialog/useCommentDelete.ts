import type { SubmitEvent } from "react";

import { useForm } from "@inertiajs/react";

import { destroy as destroyComment } from "@/shared/wayfinder/actions/App/Modules/Comment/Controllers/CommentController";

import type { DeletedComment } from "../../types/comment";
import { useCommentRequestError } from "../forms/useCommentRequestError";

interface UseCommentDeleteOptions {
  commentId: number;
  onDeleted: (deletedComment: DeletedComment) => void;
}

interface UseCommentDeleteReturn {
  errorMessage: string | undefined;
  handleSubmit: (event: SubmitEvent<HTMLFormElement>) => void;
  processing: boolean;
}

/**
 * Delete a comment and keep the error of a failed attempt.
 * Use it in a component mounted only while the dialog is open, so the error is not there at the next opening.
 *
 * @param options.onDeleted Receives what the server did: take the comment out or leave it without its text.
 */
export function useCommentDelete(options: UseCommentDeleteOptions): UseCommentDeleteReturn {
  const { commentId, onDeleted } = options;

  const { processing, submit } = useForm({});

  const { clearRequestError, requestError, requestErrorHandlers } = useCommentRequestError({
    failedKey: "comment/thread.errors.delete_failed",
    throttledKey: "comment/thread.errors.delete_throttled",
  });

  const handleSubmit = (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault();

    if (processing) return;

    clearRequestError();

    submit(destroyComment(commentId), {
      ...requestErrorHandlers,
      only: ["post"],
      preserveScroll: true,
      preserveState: true,
      onSuccess: (page) => {
        const deletedComment = page.flash["deletedComment"] as DeletedComment | undefined;

        onDeleted(deletedComment ?? { id: commentId, permanently: true });
      },
    });
  };

  return { errorMessage: requestError ?? undefined, handleSubmit, processing };
}
