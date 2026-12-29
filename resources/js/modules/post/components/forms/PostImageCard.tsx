import type { ChangeEvent, DragEvent, JSX, RefObject } from "react";

import { cn } from "@/shared/lib";

import { ACCEPTED_IMAGE_TYPES } from "../../constants/postImage";
import PostImageEmptyState from "./PostImageEmptyState";
import PostImagePreview from "./PostImagePreview";

interface PostImageCardProps {
  errorId: string;
  fileInputRef: RefObject<HTMLInputElement | null>;
  handleDragLeave: () => void;
  handleDragOver: (event: DragEvent<HTMLDivElement>) => void;
  handleImageChange: (event: ChangeEvent<HTMLInputElement>) => void;
  handleImageDrop: (event: DragEvent<HTMLDivElement>) => void;
  hasChangedImage: boolean;
  imageFile: File | undefined;
  isDraggingOver: boolean;
  openFilePicker: () => void;
  removeImage: () => void;
}

function PostImageCard(props: PostImageCardProps): JSX.Element {
  const {
    errorId,
    fileInputRef,
    handleDragLeave,
    handleDragOver,
    handleImageChange,
    handleImageDrop,
    hasChangedImage,
    imageFile,
    isDraggingOver,
    openFilePicker,
    removeImage,
  } = props;

  return (
    <div
      className={cn(
        "flex min-h-64 flex-col rounded-md border border-dashed dark:border-[#343434]",
        isDraggingOver && "border-ring bg-accent/50 dark:border-ring",
      )}
      onDragLeave={handleDragLeave}
      onDragOver={handleDragOver}
      onDrop={handleImageDrop}
    >
      {imageFile ? (
        <PostImagePreview
          errorId={errorId}
          imageFile={imageFile}
          key={`${imageFile.name}-${imageFile.size}-${imageFile.lastModified}`}
          openFilePicker={openFilePicker}
          removeImage={removeImage}
          shouldFocus={hasChangedImage}
        />
      ) : (
        <PostImageEmptyState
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

export default PostImageCard;
