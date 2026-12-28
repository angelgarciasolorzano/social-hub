<?php

declare(strict_types=1);

/**
 * Texts to create a post (`modules/post`): the dialog, the form, the image, the validation and the server
 * notices. Shared on every page, because the button is in the header.
 */
return [
    'dialog' => [
        'open' => 'Create post',
        'title' => 'Create post',
        'description' => 'Share your ideas and thoughts with your friends.',
        'cancel' => 'Cancel',
        'publish' => 'Publish',
        'publishing' => 'Publishing...',
    ],

    'fields' => [
        'content' => 'Content',
        'content_placeholder' => 'Write what you want to share',
        'image' => 'Image (optional)',
    ],

    'image' => [
        'add' => 'Add an image to the post',
        'instructions' => 'Select a file or drag and drop it here.',
        'requirements' => 'JPG, PNG or WebP. The file must not be larger than 5 MB',
        'preview_alt' => 'Preview of the selected image',
        'loading' => 'Loading image...',
        'change_question' => 'Do you want to change the image or remove it?',
        'change' => 'Change',
        'remove' => 'Remove',
    ],

    'validation' => [
        'content_required' => 'The content of the post is required',
        'content_min' => 'The content of the post must be at least :min characters long',
        'image_mimes' => 'The file must be a png, jpg or webp image',
        'image_max' => 'The file must not be larger than 5 MB',
    ],

    'messages' => [
        'created' => 'Post created successfully',
        'view' => 'View post',
        'failed' => 'The post could not be created, please try again',
        'image_failed' => 'The image could not be uploaded, please try again',
    ],
];
