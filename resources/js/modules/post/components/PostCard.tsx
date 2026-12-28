import type { JSX } from "react";
import { useState } from "react";

import { Link } from "@inertiajs/react";

import { LuImageOff, LuMessageCircle } from "react-icons/lu";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { Button } from "@/shared/components/shadcn/ui/button";
import { UserProfileLink, UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useDateTime, useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

import { rememberOpenedPost } from "../hooks/useOpenedPost";
import type { Post } from "../types/post";
import PostCardMenu from "./PostCardMenu";
import PostLikeButton from "./PostLikeButton";
import PostText from "./PostText";

interface PostCardProps {
  isFullView?: boolean;
  post: Post;
}

function PostCard({ isFullView = false, post }: PostCardProps): JSX.Element {
  return isFullView ? <FullPostCard post={post} /> : <PostSummaryCard post={post} />;
}

type PostViewProps = Pick<PostCardProps, "post">;

function PostSummaryCard({ post }: PostViewProps): JSX.Element {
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
            className="h-11 gap-2 px-2.5 text-[15px] text-muted-foreground tabular-nums"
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

function FullPostCard({ post }: PostViewProps): JSX.Element {
  const { t, tChoice } = useTranslation();
  const { formatLongDate } = useDateTime();

  const deletedAuthor = t("post/card.author.deleted");
  const authorName = post.user?.name ?? deletedAuthor;

  return (
    <article
      aria-label={t("post/card.page.title", { name: authorName })}
      className="rounded-xl border bg-card px-4 pt-4 pb-1.5 text-card-foreground sm:px-5"
    >
      <header className="flex items-center gap-3">
        <UserProfilePicture className="size-11" user={post.user} />

        <div className="min-w-0 flex-1">
          <UserProfileLink deletedUserLabel={deletedAuthor} user={post.user} />

          <time className="block text-sm text-muted-foreground" dateTime={post.createdAt}>
            {formatLongDate(post.createdAt)}
          </time>
        </div>

        <PostCardMenu authorName={authorName} postId={post.id} />
      </header>

      <p className="mt-3.5 text-[17px] leading-normal wrap-anywhere whitespace-pre-line">
        {post.content}
      </p>

      {post.image && (
        <PostImage authorName={authorName} className="mt-3.5 sm:h-90" src={post.image} />
      )}

      <footer className="mt-1 -ml-3 flex flex-wrap items-center gap-x-2">
        <PostLikeButton likesInfo={post.likesInfo} postId={post.id} />

        <span className="flex h-11 items-center gap-2 px-3 text-[15px] font-medium text-muted-foreground tabular-nums">
          <LuMessageCircle aria-hidden="true" className="size-5" />

          {tChoice("post/card.comments.count", post.commentsCount, { count: post.commentsCount })}
        </span>
      </footer>
    </article>
  );
}

interface PostImageProps {
  authorName: string;
  className: string;
  isLazy?: boolean;
  src: string;
}

function PostImage({ authorName, className, isLazy = false, src }: PostImageProps): JSX.Element {
  const { t } = useTranslation();

  const [hasFailed, setHasFailed] = useState<boolean>(false);

  const imageClassName = cn("h-60 w-full rounded-xl bg-muted", className);

  if (hasFailed) {
    return (
      <div
        className={cn(
          "flex flex-col items-center justify-center gap-2 px-4 text-center text-sm text-muted-foreground",
          imageClassName,
        )}
      >
        <LuImageOff aria-hidden="true" className="size-6" />

        {t("post/card.content.image_error")}
      </div>
    );
  }

  return (
    <img
      alt={t("post/card.content.image_alt", { name: authorName })}
      className={cn("object-cover", imageClassName)}
      loading={isLazy ? "lazy" : "eager"}
      onError={() => {
        setHasFailed(true);
      }}
      src={src}
    />
  );
}

export default PostCard;
