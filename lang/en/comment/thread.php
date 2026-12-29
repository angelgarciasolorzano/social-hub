<?php

declare(strict_types=1);

/**
 * Texts of the comments of a post (`modules/comment`): the list and its order, the replies, the field to
 * write, the linked comment, the server notices and the validation.
 */
return [
    'list' => [
        'title' => 'Comments',
        'empty_title' => 'No comments yet',
        'empty_description' => 'Be the first to comment.',
        'loading' => 'Loading comments...',
        'loading_more' => 'Loading more...',
        'load_failed' => 'The comments could not be loaded.',
        'load_more_failed' => 'More comments could not be loaded.',
        'retry' => 'Try again',
        'end' => 'You have seen every comment',
    ],

    'sort' => [
        'label' => 'Sort comments',
        'newest' => 'Newest first',
        'oldest' => 'Oldest first',
    ],

    'replies' => [
        'show' => '{1} Show :count reply|[0,*] Show :count replies',
        'hide' => 'Hide replies',
        'show_more' => 'Show more replies',
        'loading' => 'Loading replies...',
        'loading_more' => 'Loading more replies...',
        'load_failed' => 'The replies could not be loaded.',
        'load_more_failed' => 'More replies could not be loaded.',
    ],

    'card' => [
        'deleted' => 'Deleted comment',
        'deleted_author' => 'Deleted user',
        'edited' => 'edited',
        'edited_at' => 'Edited on :date',
        'replying_to' => 'Replying to',
        'reply' => 'Reply',
        'reply_label' => 'Reply to :name',
        'like' => 'Like',
        'likes_count' => '{1} :count like|[0,*] :count likes',
        'like_throttled' => 'Too many attempts, wait a moment.',
        'like_failed' => 'Your like could not be updated.',
    ],

    'menu' => [
        'label' => 'Actions for the comment by :name',
        'copy_link' => 'Copy link',
        'link_copied' => 'Link copied',
        'copy_failed' => 'The link could not be copied.',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],

    'composer' => [
        'comment_label' => 'New comment',
        'comment_placeholder' => 'Write your comment',
        'reply_label' => 'Your reply to :name',
        'reply_placeholder' => 'Write your reply',
        'edit_label' => 'Comment text',
        'publish' => 'Comment',
        'publishing' => 'Publishing...',
        'reply' => 'Reply',
        'save' => 'Save',
        'saving' => 'Saving...',
        'cancel' => 'Cancel',
        'characters' => ':current / :max characters',
        'close' => 'Close',
        'show_more' => 'Show more',
        'show_less' => 'Show less',
    ],

    'delete_dialog' => [
        'title' => 'Delete comment',
        'description' => 'Are you sure you want to delete this comment? This action cannot be undone.',
        'confirm' => 'Delete',
        'deleting' => 'Deleting...',
        'cancel' => 'Cancel',
    ],

    'linked' => [
        'comment' => 'Linked comment',
        'reply' => 'Linked reply',
        'missing' => 'The comment you are looking for is no longer available.',
    ],

    'errors' => [
        'publish_throttled' => 'You are commenting too fast. Wait a moment and try again.',
        'publish_failed' => 'The comment could not be published. Try again.',
        'update_throttled' => 'You are editing too fast. Wait a moment and try again.',
        'update_failed' => 'The comment could not be saved. Try again.',
        'delete_throttled' => 'You are deleting too fast. Wait a moment and try again.',
        'delete_failed' => 'The comment could not be deleted. Try again.',
        'network' => 'Could not connect to the server. Check your connection.',
    ],

    'messages' => [
        'created' => 'Comment published successfully',
        'updated' => 'Comment updated successfully',
        'deleted' => 'Comment deleted successfully',
    ],

    'validation' => [
        'content_required' => 'The comment is required',
        'content_max' => 'The comment must not be longer than :max characters',
    ],
];
