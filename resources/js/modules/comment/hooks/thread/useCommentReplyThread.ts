import { useEffect, useEffectEvent, useState } from "react";

import { useHistoryState } from "@/shared/hooks";

import type { Comment, DeletedComment } from "../../types/comment";
import type { CommentDrafts } from "./useCommentDrafts";
import { useCommentReplies } from "./useCommentReplies";

interface UseCommentReplyThreadOptions {
  comment: Comment;
  isLinkedThread: boolean;
  linkedReply: Comment | null;
  onRepliesCountChange: (delta: number) => void;
  onReplyDeleted?: ((deletedReply: DeletedComment) => void) | undefined;
  onReplyUpdated?: ((replyId: number, content: string) => void) | undefined;
  replyDrafts: CommentDrafts;
}

interface UseCommentReplyThreadReturn {
  closeReplyDialog: (content: string) => void;
  handleReplyDeleted: (deletedReply: DeletedComment) => void;
  handleReplyPublished: (reply: Comment) => void;
  handleReplyUpdated: (replyId: number, content: string) => void;
  hasFailed: boolean;
  hasLoaded: boolean;
  hasMoreReplies: boolean;
  isLoading: boolean;
  isOpen: boolean;
  isReplyDialogOpen: boolean;
  isRestored: boolean;
  loadMoreReplies: () => void;
  openReplyDialog: (target: Comment, replyButton: HTMLButtonElement) => void;
  replies: Comment[];
  replyButton: HTMLButtonElement | null;
  replyTarget: Comment | null;
  retryLoad: () => void;
  toggleReplies: () => void;
}

/**
 * Open and close the replies of a comment, and the dialog to reply to it or to one of its replies.
 * The last target stays after closing, so the dialog keeps its content while it goes away.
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
    replyDrafts,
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

  const [replyTarget, setReplyTarget] = useState<Comment | null>(null);
  const [isReplyDialogOpen, setIsReplyDialogOpen] = useState<boolean>(false);

  const [replyButton, setReplyButton] = useState<HTMLButtonElement | null>(null);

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
  };

  const openReplyDialog = (target: Comment, openingButton: HTMLButtonElement) => {
    setReplyButton(openingButton);
    setReplyTarget(target);
    setIsReplyDialogOpen(true);
  };

  const closeReplyDialog = (content: string) => {
    if (replyTarget !== null) replyDrafts.saveDraft(replyTarget.id, content);

    setIsReplyDialogOpen(false);
  };

  const handleReplyPublished = (reply: Comment) => {
    addReply(reply);
    onRepliesCountChange(1);
    openReplies();
    closeReplyDialog("");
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
    closeReplyDialog,
    handleReplyDeleted,
    handleReplyPublished,
    handleReplyUpdated,
    hasFailed,
    hasLoaded,
    hasMoreReplies,
    isLoading,
    isOpen,
    isReplyDialogOpen,
    isRestored,
    loadMoreReplies,
    openReplyDialog,
    replies,
    replyButton,
    replyTarget,
    retryLoad: hasLoaded ? loadMoreReplies : loadReplies,
    toggleReplies,
  };
}
