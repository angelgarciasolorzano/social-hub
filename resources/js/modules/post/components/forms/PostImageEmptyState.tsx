import type { JSX } from "react";

import { IoCloudUploadOutline } from "react-icons/io5";

import { useTranslation } from "@/shared/hooks";

interface PostImageEmptyStateProps {
  errorId: string;
  openFilePicker: () => void;
  shouldFocus: boolean;
}

function PostImageEmptyState(props: PostImageEmptyStateProps): JSX.Element {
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

export default PostImageEmptyState;
