import type { JSX } from "react";
import { useState } from "react";

import { LuImageOff } from "react-icons/lu";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

interface PostImageProps {
  authorName: string;
  className: string;
  isLazy?: boolean;
  src: string;
}

function PostImage(props: PostImageProps): JSX.Element {
  const { authorName, className, isLazy = false, src } = props;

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

export default PostImage;
