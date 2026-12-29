<?php

declare(strict_types=1);

/**
 * Texts of the post card (`modules/post/components/PostCard`), on the home feed, on the profile and on
 * the post page, with the back button of that page.
 */
return [
    'author' => [
        'deleted' => 'Deleted user',
    ],

    'content' => [
        'show_more' => 'Show more',
        'show_more_label' => 'Show the full post by :name',
        'image_alt' => 'Image of the post by :name',
        'image_error' => 'The image could not be loaded.',
    ],

    'likes' => [
        'like' => 'Like',
        'count' => '{1} :count like|[0,*] :count likes',
        'throttled' => 'Too many attempts, wait a moment.',
        'failed' => 'Your like could not be updated.',
    ],

    'comments' => [
        'open' => 'View the comments on the post by :name',
        'count' => '{1} :count comment|[0,*] :count comments',
        'write' => 'Write a comment',
    ],

    'menu' => [
        'label' => 'Options for the post by :name',
        'copy_link' => 'Copy link',
        'link_copied' => 'Link copied',
        'copy_failed' => 'The link could not be copied.',
    ],

    'page' => [
        'title' => 'Post by :name',
        'heading' => 'Post',
        'back' => 'Back',
    ],
];
