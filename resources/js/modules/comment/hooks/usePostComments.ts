import { router, usePage } from "@inertiajs/react";

import type {
  Comment,
  CommentSort,
  DeletedComment,
  LinkedCommentThread,
  PostCommentsPageProps,
} from "../types/comment";
import {
  addComment as addCommentToList,
  asDeleted,
  changeComment,
  changeLinkedComment,
  type CommentChange,
  withContent,
  withRepliesDelta,
} from "../utils/commentList";

interface UsePostCommentsReturn {
  addComment: (comment: Comment) => void;
  changeRepliesCount: (commentId: number, delta: number) => void;
  comments: Comment[];
  commentSort: CommentSort;
  hasMoreComments: boolean;
  linkedComment: LinkedCommentThread | null;
  removeComment: (deletedComment: DeletedComment) => void;
  updateCommentContent: (commentId: number, content: string) => void;
}

/**
 * Read the comments of the post page and apply what the viewer publishes, edits or deletes without loading the list again,
 * so the loaded pages and the scroll position stay as they are.
 * The changes are saved in the page props: they are still there after going to another page and back.
 */
export function usePostComments(): UsePostCommentsReturn {
  const { props, scrollProps } = usePage<PostCommentsPageProps>();
  const { comments, commentSort, linkedComment } = props;

  const hasMoreComments = (scrollProps?.["comments"]?.nextPage ?? null) !== null;

  // With the oldest first, a new comment goes after pages that may not be loaded: it arrives with the last one.
  const addComment = (newComment: Comment) => {
    if (commentSort === "oldest" && hasMoreComments) return;

    replaceComments((currentComments) =>
      addCommentToList(currentComments, newComment, commentSort === "newest" ? "start" : "end"),
    );
  };

  const updateCommentContent = (commentId: number, content: string) => {
    applyChange(commentId, withContent(content));
  };

  const removeComment = (deletedComment: DeletedComment) => {
    applyChange(deletedComment.id, asDeleted(deletedComment));
  };

  const changeRepliesCount = (commentId: number, delta: number) => {
    applyChange(commentId, withRepliesDelta(delta));
  };

  return {
    addComment,
    changeRepliesCount,
    comments: comments.data,
    commentSort,
    hasMoreComments,
    linkedComment,
    removeComment,
    updateCommentContent,
  };
}

/**
 * Change a comment wherever the page shows it: in the list or as the linked one.
 */
function applyChange(commentId: number, change: CommentChange): void {
  router.replace<PostCommentsPageProps>({
    preserveScroll: true,
    preserveState: true,
    props: (currentProps) => ({
      ...currentProps,
      comments: {
        ...currentProps.comments,
        data: changeComment(currentProps.comments.data, commentId, change),
      },
      linkedComment: changeLinkedComment(currentProps.linkedComment, commentId, change),
    }),
  });
}

function replaceComments(replace: (currentComments: Comment[]) => Comment[]): void {
  router.replaceProp("comments.data", (currentComments: unknown) =>
    replace(currentComments as Comment[]),
  );
}
