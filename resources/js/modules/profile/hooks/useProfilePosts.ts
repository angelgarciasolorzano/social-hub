import { useEffect, useRef, useState } from "react";

import { router } from "@inertiajs/react";

interface UseProfilePostsReturn {
  isLoadingPosts: boolean;
}

/**
 * Load the posts of the profile again when the viewer gains or loses the right to see them, whoever changed the friendship.
 * Any other change of the friendship leaves the list, and its loaded pages, as they are.
 */
export function useProfilePosts(canSeePosts: boolean): UseProfilePostsReturn {
  const [loadedFor, setLoadedFor] = useState<boolean>(canSeePosts);

  const requestedFor = useRef<boolean>(canSeePosts);

  useEffect(() => {
    if (requestedFor.current === canSeePosts) return;

    requestedFor.current = canSeePosts;

    router.reload({
      only: ["posts"],
      reset: ["posts"],
      onFinish: () => {
        setLoadedFor(canSeePosts);
      },
    });
  }, [canSeePosts]);

  return { isLoadingPosts: loadedFor !== canSeePosts };
}
