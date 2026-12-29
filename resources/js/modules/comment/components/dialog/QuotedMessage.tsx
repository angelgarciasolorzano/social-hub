import type { JSX } from "react";
import { useState } from "react";

import { useClampedText, useDateTime, useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

interface QuotedMessageProps {
  authorName: string;
  content: string;
  createdAt: string;
}

function QuotedMessage({ authorName, content, createdAt }: QuotedMessageProps): JSX.Element {
  const { t } = useTranslation();
  const { formatLongDate, fromNow } = useDateTime();

  const { isClamped, textRef } = useClampedText(content);

  const [isExpanded, setIsExpanded] = useState<boolean>(false);

  return (
    <div>
      <p className="flex flex-wrap items-baseline gap-x-1.5 text-[15px]">
        <span className="font-semibold wrap-anywhere">{authorName}</span>

        <span aria-hidden="true" className="text-sm text-muted-foreground">
          ·
        </span>

        <time
          className="text-sm text-muted-foreground"
          dateTime={createdAt}
          title={formatLongDate(createdAt)}
        >
          {fromNow(createdAt)}
        </time>
      </p>

      <p
        className={cn(
          "text-[15px] leading-normal wrap-anywhere whitespace-pre-line",
          !isExpanded && "line-clamp-6",
        )}
        ref={textRef}
      >
        {content}
      </p>

      {(isClamped || isExpanded) && (
        <button
          aria-expanded={isExpanded}
          className="mt-1 cursor-pointer rounded-sm text-[15px] font-medium text-blue-700 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring dark:text-blue-400"
          onClick={() => {
            setIsExpanded(!isExpanded);
          }}
          type="button"
        >
          {t(
            isExpanded ? "comment/thread.composer.show_less" : "comment/thread.composer.show_more",
          )}
        </button>
      )}
    </div>
  );
}

export default QuotedMessage;
