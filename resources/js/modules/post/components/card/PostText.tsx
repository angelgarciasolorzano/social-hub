import type { JSX } from "react";

import { Link } from "@inertiajs/react";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { useTranslation } from "@/shared/hooks";

import { useClampedText } from "../../hooks/useClampedText";
import { rememberOpenedPost } from "../../hooks/useOpenedPost";

interface PostTextProps {
  authorName: string;
  content: string;
  postId: number;
}

function PostText({ authorName, content, postId }: PostTextProps): JSX.Element {
  const { t } = useTranslation();

  const { isClamped, textRef } = useClampedText(content);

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
