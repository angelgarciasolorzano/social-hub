import type { ChangeEvent, DragEvent, RefObject } from "react";
import { useRef, useState } from "react";

import type { InertiaFormProps } from "@inertiajs/react";

import type { PostFormData } from "../types/post";

interface UsePostImageReturn {
  fileInputRef: RefObject<HTMLInputElement | null>;
  handleImageChange: (event: ChangeEvent<HTMLInputElement>) => void;
  handleImageDrop: (event: DragEvent<HTMLDivElement>) => void;
  hasChangedImage: boolean;
  imageFile: File | undefined;
  openFilePicker: () => void;
  removeImage: () => void;
}

/**
 * The image of the post being written. The file lives only in the form, so the preview always shows what will
 * be sent, also after the dialog is closed and opened again.
 */
export function usePostImage(form: InertiaFormProps<PostFormData>): UsePostImageReturn {
  const [hasChangedImage, setHasChangedImage] = useState<boolean>(false);

  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const updateImage = (file: File | undefined): void => {
    form.setData("image_file", file);
    form.clearErrors("image_file");
    setHasChangedImage(true);

    // Without this, choosing the same file again would not fire a change.
    if (fileInputRef.current) fileInputRef.current.value = "";
  };

  const handleImageChange = (event: ChangeEvent<HTMLInputElement>): void => {
    const file = event.currentTarget.files?.[0];

    if (file) updateImage(file);
  };

  const handleImageDrop = (event: DragEvent<HTMLDivElement>): void => {
    event.preventDefault();

    const file = event.dataTransfer.files[0];

    if (file) updateImage(file);
  };

  return {
    fileInputRef,
    handleImageChange,
    handleImageDrop,
    hasChangedImage,
    imageFile: form.data.image_file,
    openFilePicker: () => fileInputRef.current?.click(),
    removeImage: () => {
      updateImage(undefined);
    },
  };
}
