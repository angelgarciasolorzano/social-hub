import type { JSX } from "react";

import { UserProfileLink, UserProfilePicture } from "@/shared/components/UserProfileLink";

import { useDateTime, useTranslation } from "@/shared/hooks";

import type { Post } from "../../types/post";
import PostCardMenu from "./PostCardMenu";
import PostImage from "./PostImage";

interface FullPostCardProps {
  post: Post;
}

function FullPostCard({ post }: FullPostCardProps): JSX.Element {
  const { t } = useTranslation();
  const { formatLongDate } = useDateTime();

  const deletedAuthor = t("post/card.author.deleted");
  const authorName = post.user?.name ?? deletedAuthor;

  return (
    <article
      aria-label={t("post/card.page.title", { name: authorName })}
      className="px-4 py-3.5 sm:px-5"
    >
      <header className="flex items-center gap-3">
        <UserProfilePicture className="size-11" user={post.user} />

        <div className="min-w-0 flex-1">
          <UserProfileLink deletedUserLabel={deletedAuthor} user={post.user} />
        </div>

        <PostCardMenu authorName={authorName} postId={post.id} />
      </header>

      <p className="mt-3.5 text-[17px] leading-normal wrap-anywhere whitespace-pre-line">
        {post.content}
      </p>

      {post.image && (
        <PostImage authorName={authorName} className="mt-3.5 sm:h-90" src={post.image} />
      )}

      <time className="mt-3.5 block text-[15px] text-muted-foreground" dateTime={post.createdAt}>
        {formatLongDate(post.createdAt)}
      </time>
    </article>
  );
}

export default FullPostCard;
