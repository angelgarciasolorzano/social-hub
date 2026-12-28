import type { JSX } from "react";

import { usePage } from "@inertiajs/react";

import { CharacterCounter, InputError } from "@/shared/components/form";
import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";
import { UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import type { SharedData } from "@/shared/types";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { commentComposerTexts } from "../../data/commentComposerTexts";
import { useCommentComposer } from "../../hooks/forms/useCommentComposer";
import type { CommentComposerProps } from "../../types/commentComposer";

function CommentComposer(props: CommentComposerProps): JSX.Element {
  const { kind } = props;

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
  } = useCommentComposer(props);

  const texts = commentComposerTexts[kind];
  const fieldId = kind === "comment" ? "comment-new" : `comment-${kind}-${String(props.commentId)}`;
  const counterId = `${fieldId}-count`;
  const errorId = `${fieldId}-error`;

  return (
    <form className="flex items-start gap-3" onSubmit={handleSubmit}>
      {kind !== "edit" && <UserProfilePicture className="size-9" user={auth.user} />}

      <div
        className={cn(
          "flex min-w-0 flex-1 flex-col gap-2",
          kind === "comment" && "sm:flex-row sm:items-start",
        )}
      >
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <Textarea
            aria-describedby={cn(counterId, errorMessage !== undefined && errorId)}
            aria-invalid={errorMessage !== undefined || contentLength > COMMENT_CONTENT_MAX_LENGTH}
            aria-label={t(texts.label, kind === "reply" ? { name: props.authorName } : {})}
            className="max-h-80 min-h-9 resize-none py-1.5 leading-normal md:text-[15px]"
            name="content"
            onChange={(event) => {
              changeContent(event.target.value);
            }}
            onKeyDown={handleKeyDown}
            placeholder={t(texts.placeholder)}
            readOnly={processing}
            ref={textareaRef}
            rows={1}
            value={content}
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
