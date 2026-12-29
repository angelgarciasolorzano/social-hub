import type { JSX } from "react";

import { CharacterCounter } from "@/shared/components/form";
import { Button } from "@/shared/components/shadcn/ui/button";
import { Spinner } from "@/shared/components/shadcn/ui/spinner";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import { commentComposerTexts } from "../../data/commentComposerTexts";
import type { CommentComposerKind } from "../../types/commentComposer";

interface CommentComposerActionsProps {
  canSubmit: boolean;
  className?: string;
  contentLength: number;
  counterId: string;
  kind: CommentComposerKind;
  onCancel?: () => void;
  processing: boolean;
}

function CommentComposerActions(props: CommentComposerActionsProps): JSX.Element {
  const { canSubmit, className, contentLength, counterId, kind, onCancel, processing } = props;

  const { t } = useTranslation();

  const texts = commentComposerTexts[kind];

  return (
    <div className={cn("flex shrink-0 items-center justify-end gap-3", className)}>
      <CharacterCounter
        className={cn("text-[13px]", contentLength === 0 && "sr-only")}
        current={contentLength}
        id={counterId}
        max={COMMENT_CONTENT_MAX_LENGTH}
        text={t("comment/thread.composer.characters", {
          current: contentLength,
          max: COMMENT_CONTENT_MAX_LENGTH,
        })}
      />

      {onCancel && (
        <Button
          className="cursor-pointer rounded-full"
          disabled={processing}
          onClick={onCancel}
          type="button"
          variant="ghost"
        >
          {t("comment/thread.composer.cancel")}
        </Button>
      )}

      <Button
        className="cursor-pointer rounded-full"
        disabled={!canSubmit || processing}
        type="submit"
      >
        {processing && <Spinner />}
        {t(processing ? texts.submitting : texts.submit)}
      </Button>
    </div>
  );
}

export default CommentComposerActions;
