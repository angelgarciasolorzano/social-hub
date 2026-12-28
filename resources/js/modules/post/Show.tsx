import type { JSX } from "react";

import { Head } from "@inertiajs/react";

import { CommentThread } from "@/modules/comment";

import { useTranslation } from "@/shared/hooks";

import { HomeLayout } from "../home";
import PostCard from "./components/PostCard";
import type { Post } from "./types/post";

interface ShowProps {
  post: Post;
}

function Show({ post }: ShowProps): JSX.Element {
  const { t } = useTranslation();

  const authorName = post.user?.name ?? t("post/card.author.deleted");

  return (
    <HomeLayout>
      <Head title={t("post/card.page.title", { name: authorName })} />

      <div className="mx-auto flex w-full max-w-2xl flex-col gap-4">
        <PostCard key={`post-${String(post.id)}`} isFullView post={post} />

        <CommentThread key={`comments-${String(post.id)}`} postId={post.id} />
      </div>
    </HomeLayout>
  );
}

export default Show;
