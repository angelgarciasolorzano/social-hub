import type { JSX } from "react";
import { useLayoutEffect, useRef, useState } from "react";

import { Link } from "@inertiajs/react";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { useTranslation } from "@/shared/hooks";

import { rememberOpenedPost } from "../hooks/useOpenedPost";

interface PostTextProps {
  authorName: string;
  content: string;
  postId: number;
}

function PostText({ authorName, content, postId }: PostTextProps): JSX.Element {
  const { t } = useTranslation();

  const [isClamped, setIsClamped] = useState<boolean>(false);

  const textRef = useRef<HTMLParagraphElement | null>(null);

  useLayoutEffect(() => {
    const text = textRef.current;

    if (text === null) return;

    const measure = () => {
      setIsClamped(text.scrollHeight > text.clientHeight + 1);
    };

    measure();

    const resizeObserver = new ResizeObserver(measure);

    resizeObserver.observe(text);

    return () => {
      resizeObserver.disconnect();
    };
  }, [content]);

  return (
    <div>
      <p className="line-clamp-6 leading-normal wrap-anywhere whitespace-pre-line" ref={textRef}>
        {content}
      </p>

      {isClamped && (
        <Link
          aria-label={`${t("post/card.content.show_more")}: ${t("post/card.content.show_more_label", { name: authorName })}`}
          className="mt-1 inline-block rounded-sm font-medium text-blue-700 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring dark:text-blue-400"
          href={showPost(postId)}
          onBefore={() => {
            rememberOpenedPost(postId);
          }}
        >
          {t("post/card.content.show_more")}
        </Link>
      )}
    </div>
  );
}

export default PostText;
