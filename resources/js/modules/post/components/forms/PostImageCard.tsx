import type { ChangeEvent, DragEvent, JSX, RefObject } from "react";
import { useCallback, useState } from "react";

import { IoCloudUploadOutline } from "react-icons/io5";

import { Loader2Icon } from "lucide-react";

import { Button } from "@/shared/components/shadcn/ui/button";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib";

const ACCEPTED_IMAGE_TYPES = "image/png,image/jpeg,image/webp";

interface PostImageCardProps {
  errorId: string;
  fileInputRef: RefObject<HTMLInputElement | null>;
  handleImageChange: (event: ChangeEvent<HTMLInputElement>) => void;
  handleImageDrop: (event: DragEvent<HTMLDivElement>) => void;
  hasChangedImage: boolean;
  imageFile: File | undefined;
  openFilePicker: () => void;
  removeImage: () => void;
}

function PostImageCard(props: PostImageCardProps): JSX.Element {
  const {
    errorId,
    fileInputRef,
    handleImageChange,
    handleImageDrop,
    hasChangedImage,
    imageFile,
    openFilePicker,
    removeImage,
  } = props;

  const [isDraggingOver, setIsDraggingOver] = useState<boolean>(false);

  return (
    <div
      className={cn(
        "flex min-h-64 flex-col rounded-md border border-dashed dark:border-[#343434]",
        isDraggingOver && "border-ring bg-accent/50 dark:border-ring",
      )}
      onDragLeave={() => {
        setIsDraggingOver(false);
      }}
      onDragOver={(event) => {
        event.preventDefault();
        setIsDraggingOver(true);
      }}
      onDrop={(event) => {
        setIsDraggingOver(false);
        handleImageDrop(event);
      }}
    >
      {imageFile ? (
        <ImagePreview
          errorId={errorId}
          imageFile={imageFile}
          key={`${imageFile.name}-${imageFile.size}-${imageFile.lastModified}`}
          openFilePicker={openFilePicker}
          removeImage={removeImage}
          shouldFocus={hasChangedImage}
        />
      ) : (
        <ImageEmptyState
          errorId={errorId}
          openFilePicker={openFilePicker}
          shouldFocus={hasChangedImage}
        />
      )}

      <input
        id="post-image"
        name="image_file"
        type="file"
        className="hidden"
        onChange={handleImageChange}
        accept={ACCEPTED_IMAGE_TYPES}
        ref={fileInputRef}
        tabIndex={-1}
      />
    </div>
  );
}

interface ImagePreviewProps {
  errorId: string;
  imageFile: File;
  openFilePicker: () => void;
  removeImage: () => void;
  shouldFocus: boolean;
}

type ImageStatus = "failed" | "loaded" | "loading";

function ImagePreview(props: ImagePreviewProps): JSX.Element {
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

interface ImageEmptyStateProps {
  errorId: string;
  openFilePicker: () => void;
  shouldFocus: boolean;
}

function ImageEmptyState(props: ImageEmptyStateProps): JSX.Element {
  const { errorId, openFilePicker, shouldFocus } = props;

  const { t } = useTranslation();

  return (
    <button
      aria-describedby={`post-image-requirements ${errorId}`}
      aria-label={t("post/form.image.add")}
      autoFocus={shouldFocus}
      className="flex flex-1 cursor-pointer flex-col items-center justify-center gap-2 rounded-md p-4 text-center outline-none hover:bg-gray-50 focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:hover:bg-[#1D1D1D]/30"
      onClick={openFilePicker}
      type="button"
    >
      <span className="rounded-full bg-accent p-2">
        <IoCloudUploadOutline aria-hidden="true" className="h-6 w-6 text-muted-foreground" />
      </span>

      <span className="text-sm font-medium dark:text-white">
        {t("post/form.image.instructions")}
      </span>

      <span className="text-xs dark:text-white/70" id="post-image-requirements">
        {t("post/form.image.requirements")}
      </span>
    </button>
  );
}

export default PostImageCard;
