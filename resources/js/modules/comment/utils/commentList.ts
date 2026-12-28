import type { Comment, DeletedComment, LinkedCommentThread } from "../types/comment";

/** Returns the comment with its change, or null to take it out. */
export type CommentChange = (comment: Comment) => Comment | null;

/**
 * Add a comment at one end of the list, unless the list already has it.
 */
export function addComment(
  comments: Comment[],
  newComment: Comment,
  position: "end" | "start",
): Comment[] {
  if (comments.some((comment) => comment.id === newComment.id)) return comments;

  return position === "start" ? [newComment, ...comments] : [...comments, newComment];
}

/**
 * Change one comment of the list. The others keep their identity and their order, and a list without it is returned as it is.
 */
export function changeComment(
  comments: Comment[],
  commentId: number,
  change: CommentChange,
): Comment[] {
  if (!comments.some((comment) => comment.id === commentId)) return comments;

  return comments.flatMap((comment) => {
    if (comment.id !== commentId) return [comment];

    const changedComment = change(comment);

    return changedComment === null ? [] : [changedComment];
  });
}

/**
 * Change the linked comment or its linked reply. Without the comment there is no thread left to show.
 */
export function changeLinkedComment(
  linkedComment: LinkedCommentThread | null,
  commentId: number,
  change: CommentChange,
): LinkedCommentThread | null {
  if (linkedComment === null) return null;

  if (linkedComment.comment.id === commentId) {
    const changedComment = change(linkedComment.comment);

    return changedComment === null ? null : { ...linkedComment, comment: changedComment };
  }

  if (linkedComment.reply?.id === commentId) {
    return { ...linkedComment, reply: change(linkedComment.reply) };
  }

  return linkedComment;
}

/**
 * Join the replies already on screen with the ones of a new page, oldest first and without repeating any.
 * A reply on screen wins over the loaded one, because it may have been edited while the page was loading.
 */
export function mergeReplies(currentReplies: Comment[], loadedReplies: Comment[]): Comment[] {
  const currentIds = new Set<number>(currentReplies.map((reply) => reply.id));

  return [
    ...currentReplies,
    ...loadedReplies.filter((loadedReply) => !currentIds.has(loadedReply.id)),
  ].sort((firstReply, secondReply) => firstReply.id - secondReply.id);
}

export function withContent(content: string): CommentChange {
  return (comment) =>
    comment.content === content
      ? comment
      : { ...comment, content, editedAt: new Date().toISOString() };
}

/**
 * Take the comment out when it was deleted for good; otherwise leave it as the server does, without its text or author.
 */
export function asDeleted({ permanently }: Pick<DeletedComment, "permanently">): CommentChange {
  return (comment) =>
    permanently
      ? null
      : {
          ...comment,
          content: null,
          editedAt: null,
          isDeleted: true,
          isMine: false,
          likesInfo: { count: 0, likedByMe: false },
          repliedTo: null,
          user: null,
        };
}

/**
 * Add to the number of replies. A deleted comment that loses its last reply disappears, as it does on the server.
 */
export function withRepliesDelta(delta: number): CommentChange {
  return (comment) => {
    const repliesCount = Math.max(0, comment.repliesInfo.repliesCount + delta);

    if (comment.isDeleted && repliesCount === 0) return null;

    return { ...comment, repliesInfo: { hasReplies: repliesCount > 0, repliesCount } };
  };
}
