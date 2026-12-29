import type { KeyboardEvent, RefObject, SubmitEvent } from "react";
import { useEffect, useRef } from "react";

import { useForm } from "@inertiajs/react";

import {
  store as storeComment,
  update as updateComment,
} from "@/shared/wayfinder/actions/App/Modules/Comment/Controllers/CommentController";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { commentComposerTexts } from "../../data/commentComposerTexts";
import { CommentType } from "../../enums/commentType";
import type { Comment } from "../../types/comment";
import type { CommentComposerProps } from "../../types/commentComposer";
import { useCommentRequestError } from "./useCommentRequestError";

interface UseCommentComposerReturn {
  canSubmit: boolean;
  changeContent: (content: string) => void;
  content: string;
  contentLength: number;
  errorMessage: string | undefined;
  handleKeyDown: (event: KeyboardEvent<HTMLTextAreaElement>) => void;
  handleSubmit: (event: SubmitEvent<HTMLFormElement>) => void;
  processing: boolean;
  textareaRef: RefObject<HTMLTextAreaElement | null>;
}

/**
 * Publish a comment, reply to one or edit one. A failed request never loses the text.
 * It only asks the server for `post`, so the counters of the post change without loading the comments again.
 * To edit, the field takes the focus when it opens, and whoever opens it gives the focus back to its button on cancel
 * or success. A new comment or a reply empties the field when it is published.
 */
export function useCommentComposer(props: CommentComposerProps): UseCommentComposerReturn {
  const { kind } = props;

  const { failed: failedKey, throttled: throttledKey } = commentComposerTexts[kind];

  const { clearErrors, data, errors, processing, setData, submit, transform } = useForm<{
    content: string;
  }>({ content: kind === "comment" ? "" : props.initialContent });

  const { clearRequestError, requestError, requestErrorHandlers } = useCommentRequestError({
    failedKey,
    throttledKey,
  });

  const textareaRef = useRef<HTMLTextAreaElement | null>(null);
  const isSubmitting = useRef<boolean>(false);

  const trimmedContent = data.content.trim();

  // The server counts whole characters, while `length` counts an emoji as two or more.
  const contentLength = Array.from(trimmedContent).length;
  const canSubmit = contentLength > 0 && contentLength <= COMMENT_CONTENT_MAX_LENGTH;

  useEffect(() => {
    if (kind !== "edit" || textareaRef.current === null) return;

    const textarea = textareaRef.current;

    textarea.focus();
    textarea.setSelectionRange(textarea.value.length, textarea.value.length);
  }, [kind]);

  const changeContent = (content: string) => {
    setData("content", content);
  };

  const handleSuccess = (savedComment: Comment | undefined) => {
    if (kind === "edit") {
      props.onUpdated(trimmedContent);

      return;
    }

    if (savedComment !== undefined) props.onPublished(savedComment);

    changeContent("");
    textareaRef.current?.focus();
  };

  const handleSubmit = (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault();

    if (!canSubmit || isSubmitting.current) return;

    if (kind === "edit" && trimmedContent === props.initialContent) {
      props.onCancel();

      return;
    }

    isSubmitting.current = true;

    clearErrors();
    clearRequestError();

    transform(({ content }) => {
      if (kind === "edit") return { content };

      return {
        commentable_id: kind === "reply" ? props.commentId : props.postId,
        commentable_type: kind === "reply" ? CommentType.COMMENT : CommentType.POST,
        content,
      };
    });

    submit(kind === "edit" ? updateComment(props.commentId) : storeComment(), {
      ...requestErrorHandlers,
      only: ["post"],
      preserveScroll: true,
      preserveState: true,
      onSuccess: (page) => {
        handleSuccess(page.flash["comment"] as Comment | undefined);
      },
      onFinish: () => {
        isSubmitting.current = false;
      },
    });
  };

  const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.nativeEvent.isComposing) return;

    if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
      event.preventDefault();
      event.currentTarget.form?.requestSubmit();
    }

    if (event.key === "Escape" && kind === "edit" && !processing) {
      event.preventDefault();
      event.stopPropagation();
      props.onCancel();
    }
  };

  return {
    canSubmit,
    changeContent,
    content: data.content,
    contentLength,
    errorMessage: errors.content ?? requestError ?? undefined,
    handleKeyDown,
    handleSubmit,
    processing,
    textareaRef,
  };
}
