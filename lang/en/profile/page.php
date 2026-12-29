<?php

declare(strict_types=1);

/**
 * Texts of the profile page (`modules/profile/Profile`): the buttons of your own profile, the accessible
 * texts of its pictures, the dialog that confirms a new one and the notice that replaces the posts of someone who is not your friend.
 */
return [
    'actions' => [
        'add_post' => 'Add post',
        'edit_profile' => 'Edit profile',
    ],

    'pictures' => [
        'cover_alt' => 'Cover photo of :name',
        'avatar_alt' => 'Profile picture of :name',
    ],

    'upload_dialog' => [
        'title' => 'Preview',
        'profile_description' => 'This is how your profile picture will look. Confirm to save it.',
        'cover_description' => 'This is how your cover photo will look. Confirm to save it.',
        'preview_alt' => 'Preview of the chosen image',
        'cancel' => 'Cancel',
        'confirm' => 'Confirm',
    ],

    'hidden' => [
        'title' => 'The content of this account is hidden',
        'no_relationship' => 'Only their friends can see their posts.',
        'request_sent' => 'You will be able to see their posts when they accept your request.',
        'request_received' => 'Accept their request to see their posts.',
        'unavailable' => 'Their posts are not available.',
    ],
];
