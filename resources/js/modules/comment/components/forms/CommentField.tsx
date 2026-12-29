import type { ChangeEvent, JSX, KeyboardEvent, RefObject } from "react";

import { InputError } from "@/shared/components/form";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";

import { cn } from "@/shared/lib/utils";

interface CommentFieldProps {
  className?: string;
  content: string;
  counterId: string;
  errorId: string;
  errorMessage: string | undefined;
  isOverLimit: boolean;
  label: string;
  onContentChange: (content: string) => void;
  onFocus?: () => void;
  onKeyDown: (event: KeyboardEvent<HTMLTextAreaElement>) => void;
  placeholder: string;
  processing: boolean;
  textareaRef: RefObject<HTMLTextAreaElement | null>;
}

function CommentField(props: CommentFieldProps): JSX.Element {
  const {
    className,
    content,
    counterId,
    errorId,
    errorMessage,
    isOverLimit,
    label,
    onContentChange,
    onFocus,
    onKeyDown,
    placeholder,
    processing,
    textareaRef,
  } = props;

  return (
    <div className="flex min-w-0 flex-1 flex-col gap-1">
      <Textarea
        aria-describedby={cn(counterId, errorMessage !== undefined && errorId)}
        aria-invalid={errorMessage !== undefined || isOverLimit}
        aria-label={label}
        className={cn(
          "min-h-9 resize-none rounded-none border-0 bg-transparent px-0 py-1.5 leading-normal shadow-none focus-visible:ring-0 md:text-base dark:bg-transparent",
          className,
        )}
        name="content"
        onChange={(event: ChangeEvent<HTMLTextAreaElement>) => {
          onContentChange(event.target.value);
        }}
        onFocus={onFocus}
        onKeyDown={onKeyDown}
        placeholder={placeholder}
        readOnly={processing}
        ref={textareaRef}
        rows={1}
        value={content}
      />

      <InputError id={errorId} message={errorMessage} role="alert" />
    </div>
  );
}

export default CommentField;
