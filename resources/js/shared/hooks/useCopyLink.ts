import { toast } from "sonner";

import { useClipboard } from "./useClipboard";
import { useTranslation } from "./useTranslation";

interface UseCopyLinkOptions {
  copiedKey: string;
  failedKey: string;
}

interface UseCopyLinkReturn {
  copyLink: (path: string) => void;
}

/**
 * Copy the full address of a page of the application and tell the person whether it worked.
 *
 * @param options.copiedKey Translation key of the notice shown when the link was copied.
 * @param options.failedKey Translation key of the notice shown when the browser did not allow it.
 */
export function useCopyLink(options: UseCopyLinkOptions): UseCopyLinkReturn {
  const { copiedKey, failedKey } = options;

  const { t } = useTranslation();

  const [, copyToClipboard] = useClipboard();

  const copyAndNotify = async (path: string): Promise<void> => {
    const isCopied = await copyToClipboard(new URL(path, window.location.origin).href);

    if (isCopied) {
      toast.success(t(copiedKey));
    } else {
      toast.error(t(failedKey));
    }
  };

  return {
    copyLink: (path) => {
      void copyAndNotify(path);
    },
  };
}
