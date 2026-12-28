import type { JSX, KeyboardEvent, SubmitEvent } from "react";
import { useEffect, useRef, useState } from "react";

import { useForm, usePage } from "@inertiajs/react";

import {
  store as storeComment,
  update as updateComment,
} from "@/shared/wayfinder/actions/App/Modules/Comment/Controllers/CommentController";

import { CharacterCounter, InputError } from "@/shared/components/form";
import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";
import { UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import type { SharedData } from "@/shared/types";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { CommentType } from "../../enums/commentType";
import type { Comment } from "../../types/comment";

const TOO_MANY_REQUESTS_STATUS = 429;

const COMPOSER_TEXTS = {
  comment: {
    failed: "comment/thread.errors.publish_failed",
    label: "comment/thread.composer.comment_label",
    placeholder: "comment/thread.composer.comment_placeholder",
    submit: "comment/thread.composer.publish",
    submitting: "comment/thread.composer.publishing",
    throttled: "comment/thread.errors.publish_throttled",
  },
  edit: {
    failed: "comment/thread.errors.update_failed",
    label: "comment/thread.composer.edit_label",
    placeholder: "comment/thread.composer.comment_placeholder",
    submit: "comment/thread.composer.save",
    submitting: "comment/thread.composer.saving",
    throttled: "comment/thread.errors.update_throttled",
  },
  reply: {
    failed: "comment/thread.errors.publish_failed",
    label: "comment/thread.composer.reply_label",
    placeholder: "comment/thread.composer.reply_placeholder",
    submit: "comment/thread.composer.reply",
    submitting: "comment/thread.composer.publishing",
    throttled: "comment/thread.errors.publish_throttled",
  },
} as const;

interface NewCommentProps {
  kind: "comment";
  onPublished: (comment: Comment) => void;
  postId: number;
}

interface ReplyProps {
  authorName: string;
  commentId: number;
  kind: "reply";
  onCancel: () => void;
  onPublished: (reply: Comment) => void;
}

interface EditProps {
  commentId: number;
  initialContent: string;
  kind: "edit";
  onCancel: () => void;
  onUpdated: (content: string) => void;
}

type CommentComposerProps = EditProps | NewCommentProps | ReplyProps;

/**
 * The field to comment on a post, reply to a comment or edit one, in the place where the text will be.
 * It only asks the server for `post`, so the counters of the post change without loading the comments again.
 * To reply or edit, whoever opens it gives the focus back to its button on cancel or success.
 */
function CommentComposer(props: CommentComposerProps): JSX.Element {
  const { kind } = props;

  const { t } = useTranslation();
  const { auth } = usePage<SharedData>().props;

  const { clearErrors, data, errors, processing, setData, submit, transform } = useForm<{
    content: string;
  }>({ content: kind === "edit" ? props.initialContent : "" });

  const [serverError, setServerError] = useState<null | string>(null);

  const textareaRef = useRef<HTMLTextAreaElement | null>(null);
  const isSubmitting = useRef<boolean>(false);

  const texts = COMPOSER_TEXTS[kind];
  const fieldId = kind === "comment" ? "comment-new" : `comment-${kind}-${String(props.commentId)}`;
  const counterId = `${fieldId}-count`;
  const errorId = `${fieldId}-error`;

  const trimmedContent = data.content.trim();

  // The server counts whole characters, while `length` counts an emoji as two or more.
  const contentLength = Array.from(trimmedContent).length;
  const canSubmit = contentLength > 0 && contentLength <= COMMENT_CONTENT_MAX_LENGTH;

  const label = t(texts.label, kind === "reply" ? { name: props.authorName } : {});
  const errorMessage = errors.content ?? serverError ?? undefined;

  useEffect(() => {
    if (kind === "comment" || textareaRef.current === null) return;

    const textarea = textareaRef.current;

    textarea.focus();
    textarea.setSelectionRange(textarea.value.length, textarea.value.length);
  }, [kind]);

  const handleSuccess = (savedComment: Comment | undefined) => {
    if (kind === "edit") {
      props.onUpdated(trimmedContent);

      return;
    }

    if (savedComment !== undefined) props.onPublished(savedComment);

    if (kind === "comment") {
      setData("content", "");
      textareaRef.current?.focus();
    }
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
    setServerError(null);

    transform(({ content }) => {
      if (kind === "edit") return { content };

      return {
        commentable_id: kind === "reply" ? props.commentId : props.postId,
        commentable_type: kind === "reply" ? CommentType.COMMENT : CommentType.POST,
        content,
      };
    });

    submit(kind === "edit" ? updateComment(props.commentId) : storeComment(), {
      only: ["post"],
      preserveScroll: true,
      preserveState: true,
      onHttpException: (response) => {
        setServerError(
          t(response.status === TOO_MANY_REQUESTS_STATUS ? texts.throttled : texts.failed),
        );

        return false;
      },
      onNetworkError: () => {
        setServerError(t("comment/thread.errors.network"));

        return false;
      },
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

    if (event.key === "Escape" && kind !== "comment" && !processing) {
      event.preventDefault();
      event.stopPropagation();
      props.onCancel();
    }
  };

  return (
    <form className="flex items-start gap-3" onSubmit={handleSubmit}>
      {kind !== "edit" && (
        <UserProfilePicture className={kind === "comment" ? "size-9" : "size-7"} user={auth.user} />
      )}

      <div
        className={cn("flex min-w-0 flex-1 gap-2", kind === "comment" ? "items-start" : "flex-col")}
      >
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <Textarea
            aria-describedby={cn(counterId, errorMessage !== undefined && errorId)}
            aria-invalid={errorMessage !== undefined || contentLength > COMMENT_CONTENT_MAX_LENGTH}
            aria-label={label}
            className="max-h-80 min-h-9 resize-none py-1.5 leading-normal md:text-[15px]"
            name="content"
            onChange={(event) => {
              setData("content", event.target.value);
            }}
            onKeyDown={handleKeyDown}
            placeholder={t(texts.placeholder)}
            readOnly={processing}
            ref={textareaRef}
            rows={1}
            value={data.content}
          />

          <CharacterCounter
            className={cn(contentLength === 0 && "sr-only")}
            current={contentLength}
            id={counterId}
            max={COMMENT_CONTENT_MAX_LENGTH}
            text={t("comment/thread.composer.characters", {
              current: contentLength,
              max: COMMENT_CONTENT_MAX_LENGTH,
            })}
          />

          <InputError id={errorId} message={errorMessage} role="alert" />
        </div>

        <div className="flex shrink-0 justify-end gap-2">
          {kind !== "comment" && (
            <Button
              className="cursor-pointer"
              disabled={processing}
              onClick={props.onCancel}
              type="button"
              variant="ghost"
            >
              {t("comment/thread.composer.cancel")}
            </Button>
          )}

          <Button className="cursor-pointer" disabled={!canSubmit || processing} type="submit">
            {processing && <Spinner />}
            {t(processing ? texts.submitting : texts.submit)}
          </Button>
        </div>
      </div>
    </form>
  );
}

export default CommentComposer;
