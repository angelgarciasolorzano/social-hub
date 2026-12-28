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

const LINKED_COMMENT_PARAM = "comment";

interface UsePostCommentsReturn {
  addComment: (comment: Comment) => void;
  changeRepliesCount: (commentId: number, delta: number) => void;
  comments: Comment[];
  commentSort: CommentSort;
  hasMoreComments: boolean;
  isLinkedCommentMissing: boolean;
  linkedComment: LinkedCommentThread | null;
  linkedCommentParam: null | string;
  removeComment: (deletedComment: DeletedComment) => void;
  updateCommentContent: (commentId: number, content: string) => void;
}

/**
 * Read the comments of the post page and apply what the viewer publishes, edits or deletes without loading the list again,
 * so the loaded pages and the scroll position stay as they are.
 * The changes are saved in the page props: they are still there after going to another page and back.
 */
export function usePostComments(): UsePostCommentsReturn {
  const { props, scrollProps, url } = usePage<PostCommentsPageProps>();
  const { comments, commentSort, linkedComment } = props;

  const hasMoreComments = (scrollProps?.["comments"]?.nextPage ?? null) !== null;
  const linkedCommentParam = readLinkedCommentParam(url);

  const listedComments =
    linkedComment === null
      ? comments.data
      : comments.data.filter((comment) => comment.id !== linkedComment.comment.id);

  const addComment = (newComment: Comment) => {
    if (commentSort === "oldest" && hasMoreComments) return;

    replaceComments((currentComments) =>
      addCommentToList(currentComments, newComment, commentSort === "newest" ? "start" : "end"),
    );
  };

  const applyChange = (commentId: number, change: CommentChange) => {
    const isUnpinned =
      linkedComment !== null && changeLinkedComment(linkedComment, commentId, change) === null;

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
      ...(isUnpinned ? { url: withoutLinkedCommentParam(url) } : {}),
    });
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
    comments: listedComments,
    commentSort,
    hasMoreComments,
    isLinkedCommentMissing: linkedCommentParam !== null && linkedComment === null,
    linkedComment,
    linkedCommentParam,
    removeComment,
    updateCommentContent,
  };
}

function replaceComments(replace: (currentComments: Comment[]) => Comment[]): void {
  router.replaceProp("comments.data", (currentComments: unknown) =>
    replace(currentComments as Comment[]),
  );
}

function readLinkedCommentParam(pageUrl: string): null | string {
  return new URL(pageUrl, window.location.origin).searchParams.get(LINKED_COMMENT_PARAM);
}

function withoutLinkedCommentParam(pageUrl: string): string {
  const { hash, pathname, searchParams } = new URL(pageUrl, window.location.origin);

  searchParams.delete(LINKED_COMMENT_PARAM);

  const query = searchParams.toString();

  return `${pathname}${query === "" ? "" : `?${query}`}${hash}`;
}
