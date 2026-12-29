import type { Comment } from "./comment";

export interface NewCommentComposerProps {
  kind: "comment";
  onPublished: (comment: Comment) => void;
  postId: number;
}

export interface ReplyComposerProps {
  authorName: string;
  commentId: number;
  initialContent: string;
  kind: "reply";
  onPublished: (reply: Comment) => void;
}

export interface EditComposerProps {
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
