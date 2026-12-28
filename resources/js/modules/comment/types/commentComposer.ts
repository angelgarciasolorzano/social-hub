import type { Comment } from "./comment";

interface NewCommentComposerProps {
  kind: "comment";
  onPublished: (comment: Comment) => void;
  postId: number;
}

interface ReplyComposerProps {
  authorName: string;
  commentId: number;
  kind: "reply";
  onCancel: () => void;
  onPublished: (reply: Comment) => void;
}

interface EditComposerProps {
  commentId: number;
  initialContent: string;
  kind: "edit";
  onCancel: () => void;
  onUpdated: (content: string) => void;
}

export type CommentComposerProps = EditComposerProps | NewCommentComposerProps | ReplyComposerProps;

export type CommentComposerKind = CommentComposerProps["kind"];

export interface CommentComposerTexts {
  failed: string;
  label: string;
  placeholder: string;
  submit: string;
  submitting: string;
  throttled: string;
}
