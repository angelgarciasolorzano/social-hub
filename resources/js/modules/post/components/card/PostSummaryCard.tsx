import type { JSX } from "react";

import { Link } from "@inertiajs/react";

import { LuMessageCircle } from "react-icons/lu";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { Button } from "@/shared/components/shadcn/ui/button";
import { UserProfileLink, UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useDateTime, useTranslation } from "@/shared/hooks";

import { rememberOpenedPost } from "../../hooks/useOpenedPost";
import type { Post } from "../../types/post";
import PostLikeButton from "../ui/PostLikeButton";
import PostCardMenu from "./PostCardMenu";
import PostImage from "./PostImage";
import PostText from "./PostText";

interface PostSummaryCardProps {
  post: Post;
}

function PostSummaryCard({ post }: PostSummaryCardProps): JSX.Element {
  const { t, tChoice } = useTranslation();
  const { formatLongDate, fromNow } = useDateTime();

  const deletedAuthor = t("post/card.author.deleted");
  const authorName = post.user?.name ?? deletedAuthor;
  const commentsCountText = tChoice("post/card.comments.count", post.commentsCount, {
    count: post.commentsCount,
  });

  return (
    <article
      aria-label={t("post/card.page.title", { name: authorName })}
      className="flex gap-3 rounded-xl border bg-card px-4 pt-4 pb-1.5 text-card-foreground sm:px-5"
    >
      <UserProfilePicture className="size-11" user={post.user} />

      <div className="min-w-0 flex-1">
        <header className="@container flex min-h-8 items-center gap-2">
          <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-1.5">
            <UserProfileLink deletedUserLabel={deletedAuthor} user={post.user} />

            <span aria-hidden="true" className="hidden text-sm text-muted-foreground @md:inline">
              ·
            </span>

            <time
              className="text-sm text-muted-foreground"
              dateTime={post.createdAt}
              title={formatLongDate(post.createdAt)}
            >
              {fromNow(post.createdAt)}
            </time>
          </div>

          <PostCardMenu authorName={authorName} postId={post.id} />
        </header>

        <PostText authorName={authorName} content={post.content} postId={post.id} />

        {post.image && (
          <PostImage authorName={authorName} className="mt-2.5 sm:h-85" isLazy src={post.image} />
        )}

        <footer className="mt-1 -ml-2.5 flex flex-wrap items-center gap-x-3">
          <PostLikeButton isCompact likesInfo={post.likesInfo} postId={post.id} />

          <Button
            asChild
            className="h-11 gap-2 px-2.5 text-[15px] text-muted-foreground tabular-nums hover:bg-blue-500/10 hover:text-blue-700 dark:hover:bg-blue-400/10 dark:hover:text-blue-400"
            variant="ghost"
          >
            <Link
              aria-label={`${commentsCountText}. ${t("post/card.comments.open", { name: authorName })}`}
              href={showPost(post.id)}
              onBefore={() => {
                rememberOpenedPost(post.id);
              }}
            >
              <LuMessageCircle aria-hidden="true" className="size-5" />

              {post.commentsCount > 0 && post.commentsCount}
            </Link>
          </Button>
        </footer>
      </div>
    </article>
  );
}

export default PostSummaryCard;
