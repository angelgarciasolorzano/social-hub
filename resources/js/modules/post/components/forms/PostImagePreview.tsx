import type { JSX } from "react";
import { useCallback, useState } from "react";

import { Loader2Icon } from "lucide-react";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useTranslation } from "@/shared/hooks";

interface PostImagePreviewProps {
  errorId: string;
  imageFile: File;
  openFilePicker: () => void;
  removeImage: () => void;
  shouldFocus: boolean;
}

type ImageStatus = "failed" | "loaded" | "loading";

function PostImagePreview(props: PostImagePreviewProps): JSX.Element {
  const { errorId, imageFile, openFilePicker, removeImage, shouldFocus } = props;

  const { t } = useTranslation();

  const [imageStatus, setImageStatus] = useState<ImageStatus>("loading");

  const showImageFile = useCallback<(image: HTMLImageElement) => () => void>(
    (image) => {
      const imageUrl = URL.createObjectURL(imageFile);

      image.src = imageUrl;

      return () => {
        URL.revokeObjectURL(imageUrl);
      };
    },
    [imageFile],
  );

  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-4 p-4">
      {imageStatus === "failed" ? (
        <p className="text-sm font-medium wrap-anywhere">{imageFile.name}</p>
      ) : (
        <div className="relative min-h-24 w-full">
          <img
            alt={t("post/form.image.preview_alt")}
            className="mx-auto max-h-60 rounded-md object-contain"
            onError={() => {
              setImageStatus("failed");
            }}
            onLoad={() => {
              setImageStatus("loaded");
            }}
            ref={showImageFile}
          />

          {imageStatus === "loading" && <ImageLoadingOverlay />}
        </div>
      )}

      <div className="flex flex-wrap items-center justify-center gap-3">
        <Button
          aria-describedby={errorId}
          autoFocus={shouldFocus}
          onClick={openFilePicker}
          type="button"
          variant="outline"
        >
          {t("post/form.image.change")}
        </Button>

        <Button onClick={removeImage} type="button" variant="destructive">
          {t("post/form.image.remove")}
        </Button>
      </div>
    </div>
  );
}

function ImageLoadingOverlay(): JSX.Element {
  const { t } = useTranslation();

  return (
    <div
      className="absolute inset-0 flex flex-col items-center justify-center gap-2 rounded-md bg-background/80 text-sm font-medium"
      role="status"
    >
      <Loader2Icon aria-hidden="true" className="size-6 animate-spin" />

      {t("post/form.image.loading")}
    </div>
  );
}

export default PostImagePreview;
