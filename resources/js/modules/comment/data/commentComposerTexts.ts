import type { CommentComposerKind, CommentComposerTexts } from "../types/commentComposer";

export const commentComposerTexts = {
  comment: {
    failed: "comment/thread.errors.publish_failed",
    label: "comment/thread.composer.comment_label",
    placeholder: "comment/thread.composer.comment_placeholder",
    submit: "comment/thread.composer.publish",
    submitting: "comment/thread.composer.publishing",
    throttled: "comment/thread.errors.publish_throttled",
  },
  edit: {
    failed: "comment/thread.errors.update_failed",
    label: "comment/thread.composer.edit_label",
    placeholder: "comment/thread.composer.comment_placeholder",
    submit: "comment/thread.composer.save",
    submitting: "comment/thread.composer.saving",
    throttled: "comment/thread.errors.update_throttled",
  },
  reply: {
    failed: "comment/thread.errors.publish_failed",
    label: "comment/thread.composer.reply_label",
    placeholder: "comment/thread.composer.reply_placeholder",
    submit: "comment/thread.composer.reply",
    submitting: "comment/thread.composer.publishing",
    throttled: "comment/thread.errors.publish_throttled",
  },
} satisfies Record<CommentComposerKind, CommentComposerTexts>;
