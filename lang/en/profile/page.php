<?php

declare(strict_types=1);

/**
 * Texts of the profile page (`modules/profile/Profile`): the buttons of your own profile, the accessible
 * texts of its pictures and the notice that replaces the posts of someone who is not your friend.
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

    'hidden' => [
        'title' => 'The content of this account is hidden',
        'no_relationship' => 'Only their friends can see their posts.',
        'request_sent' => 'You will be able to see their posts when they accept your request.',
        'request_received' => 'Accept their request to see their posts.',
        'unavailable' => 'Their posts are not available.',
    ],
];
