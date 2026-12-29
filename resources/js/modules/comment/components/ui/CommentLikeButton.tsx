import type { JSX } from "react";

import { Heart } from "lucide-react";

import { toggleComment } from "@/shared/wayfinder/actions/App/Modules/Like/Controllers/LikeController";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useLikeToggle, useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import type { LikesInfo } from "@/shared/types/likes";

interface CommentLikeButtonProps {
  commentId: number;
  initialLikesInfo: LikesInfo;
}

function CommentLikeButton(props: CommentLikeButtonProps): JSX.Element {
  const { commentId, initialLikesInfo } = props;

  const { t, tChoice } = useTranslation();

  const { error, isPending, likesInfo, toggleLike } = useLikeToggle(
    toggleComment(commentId).url,
    initialLikesInfo,
  );

  return (
    <>
      <Button
        aria-busy={isPending}
        aria-label={
          likesInfo.count > 0
            ? tChoice("comment/thread.card.likes_count", likesInfo.count, {
                count: likesInfo.count,
              })
            : t("comment/thread.card.like")
        }
        aria-pressed={likesInfo.likedByMe}
        className={cn(
          "h-9 gap-1.5 px-2.5 text-sm text-muted-foreground tabular-nums hover:bg-rose-500/10 hover:text-rose-700 dark:hover:bg-rose-400/10 dark:hover:text-rose-400",
          likesInfo.likedByMe && "text-rose-700 dark:text-rose-400",
        )}
        onClick={toggleLike}
        type="button"
        variant="ghost"
      >
        <Heart aria-hidden="true" className={cn("size-4", likesInfo.likedByMe && "fill-current")} />

        {likesInfo.count > 0 && likesInfo.count}
      </Button>

      {error !== null && (
        <span className="ml-1 text-destructive" role="alert">
          {error === "throttled"
            ? t("comment/thread.card.like_throttled")
            : t("comment/thread.card.like_failed")}
        </span>
      )}
    </>
  );
}

export default CommentLikeButton;
