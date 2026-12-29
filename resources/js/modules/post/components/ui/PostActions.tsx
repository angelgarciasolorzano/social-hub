import type { JSX } from "react";

import { LuMessageCircle } from "react-icons/lu";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useTranslation } from "@/shared/hooks";

import type { Post } from "../../types/post";
import PostLikeButton from "./PostLikeButton";

interface PostActionsProps {
  onComment: (commentButton: HTMLButtonElement) => void;
  post: Post;
}

function PostActions({ onComment, post }: PostActionsProps): JSX.Element {
  const { t, tChoice } = useTranslation();

  const commentsCountText = tChoice("post/card.comments.count", post.commentsCount, {
    count: post.commentsCount,
  });

  return (
    <div className="flex flex-wrap items-center gap-x-3">
      <Button
        aria-haspopup="dialog"
        aria-label={`${commentsCountText}. ${t("post/card.comments.write")}`}
        className="h-11 gap-2 px-2.5 text-[15px] text-muted-foreground tabular-nums hover:bg-blue-500/10 hover:text-blue-700 dark:hover:bg-blue-400/10 dark:hover:text-blue-400"
        onClick={(event) => {
          onComment(event.currentTarget);
        }}
        type="button"
        variant="ghost"
      >
        <LuMessageCircle aria-hidden="true" className="size-5" />

        {post.commentsCount > 0 && post.commentsCount}
      </Button>

      <PostLikeButton isCompact likesInfo={post.likesInfo} postId={post.id} />
    </div>
  );
}

export default PostActions;
