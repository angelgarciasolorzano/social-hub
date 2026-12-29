import type { JSX } from "react";

import { Heart } from "lucide-react";

import { togglePost } from "@/shared/wayfinder/actions/App/Modules/Like/Controllers/LikeController";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useLikeToggle, useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import type { LikesInfo } from "@/shared/types/likes";

interface PostLikeButtonProps {
  isCompact?: boolean;
  likesInfo: LikesInfo;
  postId: number;
}

function PostLikeButton(props: PostLikeButtonProps): JSX.Element {
  const { isCompact = false, likesInfo: serverLikesInfo, postId } = props;

  const { t, tChoice } = useTranslation();

  const { error, isPending, likesInfo, toggleLike } = useLikeToggle(
    togglePost(postId).url,
    serverLikesInfo,
  );

  const likesText =
    likesInfo.count > 0
      ? tChoice("post/card.likes.count", likesInfo.count, { count: likesInfo.count })
      : t("post/card.likes.like");

  return (
    <div className="flex flex-wrap items-center gap-x-2">
      <Button
        aria-busy={isPending}
        aria-label={isCompact ? likesText : undefined}
        aria-pressed={likesInfo.likedByMe}
        className={cn(
          "h-11 gap-2 px-3 text-[15px] text-muted-foreground tabular-nums hover:bg-rose-500/10 hover:text-rose-700 dark:hover:bg-rose-400/10 dark:hover:text-rose-400",
          isCompact && "px-2.5",
          likesInfo.likedByMe && "text-rose-700 dark:text-rose-400",
        )}
        onClick={toggleLike}
        type="button"
        variant="ghost"
      >
        <Heart aria-hidden="true" className={cn("size-5", likesInfo.likedByMe && "fill-current")} />

        {isCompact ? likesInfo.count > 0 && likesInfo.count : likesText}
      </Button>

      {error !== null && (
        <span className="text-sm text-destructive" role="alert">
          {error === "throttled" ? t("post/card.likes.throttled") : t("post/card.likes.failed")}
        </span>
      )}
    </div>
  );
}

export default PostLikeButton;
