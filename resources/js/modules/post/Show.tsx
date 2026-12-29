import type { JSX } from "react";

import { Head, Link } from "@inertiajs/react";

import { LuArrowLeft } from "react-icons/lu";

import { CommentThread } from "@/modules/comment";

import { home } from "@/shared/wayfinder/routes";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useTranslation } from "@/shared/hooks";

import { HomeLayout } from "../home";
import PostCard from "./components/card/PostCard";
import PostActions from "./components/ui/PostActions";
import { useOpenedPost } from "./hooks/useOpenedPost";
import type { Post } from "./types/post";

interface ShowProps {
  post: Post;
}

function Show({ post }: ShowProps): JSX.Element {
  const { t } = useTranslation();
  const { goBack } = useOpenedPost(post.id);

  const authorName = post.user?.name ?? t("post/card.author.deleted");

  return (
    <HomeLayout>
      <Head title={t("post/card.page.title", { name: authorName })} />

      <div className="mx-auto w-full max-w-2xl rounded-xl border bg-card text-card-foreground">
        <div className="flex items-center gap-2 border-b px-2 py-2 sm:px-3">
          <Button asChild size="icon" variant="ghost">
            <Link aria-label={t("post/card.page.back")} href={home()} onClick={goBack}>
              <LuArrowLeft aria-hidden="true" className="size-5" />
            </Link>
          </Button>

          <h1 className="text-lg font-semibold">{t("post/card.page.heading")}</h1>
        </div>

        <PostCard key={`post-${String(post.id)}`} isFullView post={post} />

        <CommentThread
          key={`comments-${String(post.id)}`}
          post={post}
          renderPostActions={(openCommentDialog) => (
            <PostActions onComment={openCommentDialog} post={post} />
          )}
        />
      </div>
    </HomeLayout>
  );
}

export default Show;
