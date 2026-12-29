import { useRef } from "react";

import { show as showPost } from "@/shared/wayfinder/routes/posts";

import { useCopyLink, useDialog } from "@/shared/hooks";

interface UseCommentCardMenuOptions {
  commentId: number;
  onEdit: () => void;
  postId: number;
}

interface UseCommentCardMenuReturn {
  copyCommentLink: () => void;
  handleCloseAutoFocus: (event: Event) => void;
  isDeleteDialogOpen: boolean;
  selectDelete: () => void;
  selectEdit: () => void;
  setIsDeleteDialogOpen: (isOpen: boolean) => void;
}

/**
 * The actions of the menu of a comment: copy its link, edit it and delete it.
 * The menu keeps the focus until it closes, so the edit field and the delete dialog open in `handleCloseAutoFocus`.
 */
export function useCommentCardMenu(options: UseCommentCardMenuOptions): UseCommentCardMenuReturn {
  const { commentId, onEdit, postId } = options;

  const { open: isDeleteDialogOpen, setOpen: setIsDeleteDialogOpen } = useDialog();

  const { copyLink } = useCopyLink({
    copiedKey: "comment/thread.menu.link_copied",
    failedKey: "comment/thread.menu.copy_failed",
  });

  const actionAfterClose = useRef<"delete" | "edit" | null>(null);

  const handleCloseAutoFocus = (event: Event) => {
    const action = actionAfterClose.current;

    actionAfterClose.current = null;

    if (action === null) return;

    event.preventDefault();

    if (action === "edit") {
      onEdit();
    } else {
      setIsDeleteDialogOpen(true);
    }
  };

  return {
    copyCommentLink: () => {
      copyLink(showPost.url(postId, { query: { comment: commentId } }));
    },
    handleCloseAutoFocus,
    isDeleteDialogOpen,
    selectDelete: () => {
      actionAfterClose.current = "delete";
    },
    selectEdit: () => {
      actionAfterClose.current = "edit";
    },
    setIsDeleteDialogOpen,
  };
}
