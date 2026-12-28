import type { JSX } from "react";

import { LuEllipsis, LuLink } from "react-icons/lu";

import { toast } from "sonner";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/shared/components/shadcn/ui/dropdown-menu";

import { useClipboard, useTranslation } from "@/shared/hooks";

interface PostCardMenuProps {
  authorName: string;
  postId: number;
}

function PostCardMenu({ authorName, postId }: PostCardMenuProps): JSX.Element {
  const { t } = useTranslation();
  const [, copyToClipboard] = useClipboard();

  const copyLink = async () => {
    const isCopied = await copyToClipboard(
      new URL(showPost.url(postId), window.location.origin).href,
    );

    if (isCopied) {
      toast.success(t("post/card.menu.link_copied"));
    } else {
      toast.error(t("post/card.menu.copy_failed"));
    }
  };

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          aria-label={t("post/card.menu.label", { name: authorName })}
          className="cursor-pointer text-muted-foreground"
          size="icon-sm"
          type="button"
          variant="ghost"
        >
          <LuEllipsis aria-hidden="true" />
        </Button>
      </DropdownMenuTrigger>

      <DropdownMenuContent align="end">
        <DropdownMenuItem
          className="cursor-pointer"
          onSelect={() => {
            void copyLink();
          }}
        >
          <LuLink aria-hidden="true" />
          {t("post/card.menu.copy_link")}
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

export default PostCardMenu;
