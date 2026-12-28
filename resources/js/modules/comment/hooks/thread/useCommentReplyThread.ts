import { useEffect, useEffectEvent, useRef, useState } from "react";

import { useHistoryState } from "@/shared/hooks";

import type { Comment, DeletedComment } from "../../types/comment";
import { useCommentReplies } from "../useCommentReplies";

interface UseCommentReplyThreadOptions {
  comment: Comment;
  isLinkedThread: boolean;
  linkedReply: Comment | null;
  onRepliesCountChange: (delta: number) => void;
  onReplyDeleted?: ((deletedReply: DeletedComment) => void) | undefined;
  onReplyUpdated?: ((replyId: number, content: string) => void) | undefined;
}

interface UseCommentReplyThreadReturn {
  closeComposer: () => void;
  handleReplyDeleted: (deletedReply: DeletedComment) => void;
  handleReplyPublished: (reply: Comment) => void;
  handleReplyUpdated: (replyId: number, content: string) => void;
  hasFailed: boolean;
  hasLoaded: boolean;
  hasMoreReplies: boolean;
  isLoading: boolean;
  isOpen: boolean;
  isRestored: boolean;
  loadMoreReplies: () => void;
  openComposer: (targetId: number, replyButton: HTMLButtonElement) => void;
  replies: Comment[];
  replyTargetId: null | number;
  retryLoad: () => void;
  toggleReplies: () => void;
}

/**
 * Open and close the replies of a comment, and the field to reply to it or to one of its replies (only one at a time).
 * Whether the thread is open is saved in the history entry, so it is the same after going to another page and back.
 *
 * @param options.isLinkedThread Whether the link of the page points to this comment or to one of its replies: it starts open.
 * @param options.linkedReply    The linked reply, shown before the others load.
 */
export function useCommentReplyThread(
  options: UseCommentReplyThreadOptions,
): UseCommentReplyThreadReturn {
  const {
    comment,
    isLinkedThread,
    linkedReply,
    onRepliesCountChange,
    onReplyDeleted,
    onReplyUpdated,
  } = options;

  const {
    addReply,
    hasFailed,
    hasLoaded,
    hasMoreReplies,
    isLoading,
    loadMoreReplies,
    loadReplies,
    removeReply,
    replies,
    updateReplyContent,
  } = useCommentReplies(comment.id, linkedReply === null ? [] : [linkedReply]);

  const {
    isRestored,
    setValue: setIsOpen,
    value: isOpen,
  } = useHistoryState<boolean>(
    `comment-thread-open-${String(comment.id)}`,
    isLinkedThread,
    (isCurrentlyOpen) => isCurrentlyOpen || isLinkedThread,
  );

  const [replyTargetId, setReplyTargetId] = useState<null | number>(null);

  const replyButtonRef = useRef<HTMLButtonElement | null>(null);

  const { repliesCount } = comment.repliesInfo;
  const hasReplies = repliesCount > 0;

  const loadOpenThread = useEffectEvent(() => {
    if (isOpen && hasReplies) loadReplies();
  });

  useEffect(() => {
    loadOpenThread();
  }, []);

  const openReplies = () => {
    setIsOpen(true);

    if (hasReplies) loadReplies();
  };

  const toggleReplies = () => {
    if (!isOpen) {
      openReplies();

      return;
    }

    setIsOpen(false);

    if (replyTargetId !== comment.id) setReplyTargetId(null);
  };

  const openComposer = (targetId: number, replyButton: HTMLButtonElement) => {
    replyButtonRef.current = replyButton;
    setReplyTargetId(targetId);
  };

  const closeComposer = () => {
    setReplyTargetId(null);
    replyButtonRef.current?.focus();
  };

  const handleReplyPublished = (reply: Comment) => {
    addReply(reply);
    onRepliesCountChange(1);
    openReplies();
    closeComposer();
  };

  const handleReplyUpdated = (replyId: number, content: string) => {
    updateReplyContent(replyId, content);
    onReplyUpdated?.(replyId, content);
  };

  const handleReplyDeleted = (deletedReply: DeletedComment) => {
    const isThreadGone = comment.isDeleted && repliesCount <= 1;

    if (!isThreadGone) removeReply(deletedReply);

    onReplyDeleted?.(deletedReply);
    onRepliesCountChange(-1);
  };

  return {
    closeComposer,
    handleReplyDeleted,
    handleReplyPublished,
    handleReplyUpdated,
    hasFailed,
    hasLoaded,
    hasMoreReplies,
    isLoading,
    isOpen,
    isRestored,
    loadMoreReplies,
    openComposer,
    replies,
    replyTargetId,
    retryLoad: hasLoaded ? loadMoreReplies : loadReplies,
    toggleReplies,
  };
}
