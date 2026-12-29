import type { JSX } from "react";
import { useState } from "react";

import { usePage } from "@inertiajs/react";

import { UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import type { SharedData } from "@/shared/types";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { commentComposerTexts } from "../../data/commentComposerTexts";
import { useCommentComposer } from "../../hooks/forms/useCommentComposer";
import type { EditComposerProps, NewCommentComposerProps } from "../../types/commentComposer";
import CommentComposerActions from "./CommentComposerActions";
import CommentField from "./CommentField";

type InlineCommentComposerProps = EditComposerProps | NewCommentComposerProps;

function CommentComposer(props: InlineCommentComposerProps): JSX.Element {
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

  // It stays open without the focus: closing it would move the page under the next click.
  const [isExpanded, setIsExpanded] = useState<boolean>(kind === "edit");

  const texts = commentComposerTexts[kind];
  const fieldId = kind === "comment" ? "comment-new" : `comment-edit-${String(props.commentId)}`;
  const counterId = `${fieldId}-count`;

  return (
    <form className="flex items-start gap-3" onSubmit={handleSubmit}>
      {kind === "comment" && <UserProfilePicture className="size-9" user={auth.user} />}

      <div className={cn("flex min-w-0 flex-1 gap-2", isExpanded && "flex-col")}>
        <CommentField
          className="max-h-80"
          content={content}
          counterId={counterId}
          errorId={`${fieldId}-error`}
          errorMessage={errorMessage}
          isOverLimit={contentLength > COMMENT_CONTENT_MAX_LENGTH}
          label={t(texts.label)}
          onContentChange={changeContent}
          onFocus={() => {
            setIsExpanded(true);
          }}
          onKeyDown={handleKeyDown}
          placeholder={t(texts.placeholder)}
          processing={processing}
          textareaRef={textareaRef}
        />

        <CommentComposerActions
          canSubmit={canSubmit}
          contentLength={contentLength}
          counterId={counterId}
          kind={kind}
          processing={processing}
          {...(kind === "edit" ? { onCancel: props.onCancel } : {})}
        />
      </div>
    </form>
  );
}

export default CommentComposer;
