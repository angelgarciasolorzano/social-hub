import { useState } from "react";

export interface CommentDrafts {
  drafts: Partial<Record<number, string>>;
  saveDraft: (commentId: number, content: string) => void;
}

/**
 * Keep what the person wrote in the reply dialog of each comment and did not publish, until they leave the page.
 * Use it in a component that stays mounted when the comments change their order.
 */
export function useCommentDrafts(): CommentDrafts {
  const [drafts, setDrafts] = useState<Partial<Record<number, string>>>({});

  const saveDraft = (commentId: number, content: string) => {
    setDrafts((currentDrafts) => ({ ...currentDrafts, [commentId]: content }));
  };

  return { drafts, saveDraft };
}
