import { useState } from "react";

import type { HttpResponse } from "@inertiajs/core";

import { useTranslation } from "@/shared/hooks";

const TOO_MANY_REQUESTS_STATUS = 429;

interface UseCommentRequestErrorOptions {
  failedKey: string;
  throttledKey: string;
}

interface UseCommentRequestErrorReturn {
  clearRequestError: () => void;
  requestError: null | string;
  requestErrorHandlers: {
    onHttpException: (response: Pick<HttpResponse, "status">) => false;
    onNetworkError: () => false;
  };
}

/**
 * Keep the message of a comment request that failed without validation errors, to show it next to its form.
 * Pass `requestErrorHandlers` to the visit: they also stop Inertia from showing its own error screen.
 *
 * @param options.failedKey    Translation key for any other error of the server.
 * @param options.throttledKey Translation key for too many requests (429).
 */
export function useCommentRequestError(
  options: UseCommentRequestErrorOptions,
): UseCommentRequestErrorReturn {
  const { failedKey, throttledKey } = options;

  const { t } = useTranslation();

  const [requestError, setRequestError] = useState<null | string>(null);

  return {
    clearRequestError: () => {
      setRequestError(null);
    },
    requestError,
    requestErrorHandlers: {
      onHttpException: (response) => {
        setRequestError(t(response.status === TOO_MANY_REQUESTS_STATUS ? throttledKey : failedKey));

        return false;
      },
      onNetworkError: () => {
        setRequestError(t("comment/thread.errors.network"));

        return false;
      },
    },
  };
}
