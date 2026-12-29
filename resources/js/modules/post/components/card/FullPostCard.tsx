import type { JSX } from "react";

import { LuMessageCircle } from "react-icons/lu";

import { UserProfileLink, UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useDateTime, useTranslation } from "@/shared/hooks";

import type { Post } from "../../types/post";
import PostLikeButton from "../ui/PostLikeButton";
import PostCardMenu from "./PostCardMenu";
import PostImage from "./PostImage";

interface FullPostCardProps {
  post: Post;
}

function FullPostCard({ post }: FullPostCardProps): JSX.Element {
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

export default FullPostCard;
