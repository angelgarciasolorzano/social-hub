import { useEffect, useEffectEvent, useState } from "react";

import { useHttp } from "@inertiajs/react";

import type { LikesInfo, LikeToggleResponse } from "../types/likes";

const TOO_MANY_REQUESTS_STATUS = 429;

export type LikeToggleError = "failed" | "throttled";

interface UseLikeToggleReturn {
  error: LikeToggleError | null;
  isPending: boolean;
  likesInfo: LikesInfo;
  toggleLike: () => void;
}

/**
 * Like or unlike a likeable (post or comment), updating the count and the state at once and reverting them if the request fails.
 * A repeated call while a request is pending is ignored.
 * New values from the server replace the current ones, except while a request is pending: its response is more recent.
 *
 * @param toggleUrl URL of the toggle endpoint, e.g. `toggleComment(id).url`.
 * @param serverLikesInfo The likes the page received.
 * @returns The current likes and an error code for the button to translate.
 */
export function useLikeToggle(toggleUrl: string, serverLikesInfo: LikesInfo): UseLikeToggleReturn {
  const [error, setError] = useState<LikeToggleError | null>(null);

  const {
    data: likesInfo,
    post,
    processing,
    setData,
  } = useHttp<LikesInfo, LikeToggleResponse>(serverLikesInfo);

  const syncWithServer = useEffectEvent((count: number, likedByMe: boolean) => {
    if (processing) return;
    if (likesInfo.count === count && likesInfo.likedByMe === likedByMe) return;

    setData({ count, likedByMe });
  });

  useEffect(() => {
    syncWithServer(serverLikesInfo.count, serverLikesInfo.likedByMe);
  }, [serverLikesInfo.count, serverLikesInfo.likedByMe]);

  const toggleLike = () => {
    if (processing) return;

    setError(null);

    post(toggleUrl, {
      optimistic: (currentLikesInfo) => ({
        count: Math.max(0, currentLikesInfo.count + (currentLikesInfo.likedByMe ? -1 : 1)),
        likedByMe: !currentLikesInfo.likedByMe,
      }),
      onSuccess: (response) => {
        setData({ count: response.likesCount, likedByMe: response.liked });
      },
      onHttpException: (response) => {
        setError(response.status === TOO_MANY_REQUESTS_STATUS ? "throttled" : "failed");

        return false;
      },
      onNetworkError: () => {
        setError("failed");

        return false;
      },
    }).catch(() => undefined);
  };

  return { error, isPending: processing, likesInfo, toggleLike };
}
