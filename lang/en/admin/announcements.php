<?php

declare(strict_types=1);

/**
 * Texts of the Announcements section of the admin panel: the resource, form, table, detail and preview.
 */
return [
    'resource' => [
        'model_label' => 'announcement',
        'plural_model_label' => 'announcements',
        'navigation_label' => 'Announcements',
    ],

    'sections' => [
        'content' => 'Content',
        'display' => 'Display',
        'button' => 'Button',
        'history' => 'History',
        'schedule' => 'Schedule',
        'translations' => 'Languages',
    ],

    'section_descriptions' => [
        'content' => 'What users read in each language, with its image and the button link.',
        'display' => 'How, to whom and when the announcement is shown.',
        'history' => 'Who created the announcement and when it last changed.',
    ],

    'fields' => [
        'title' => 'Title',
        'message' => 'Message',
        'image' => 'Image',
        'type' => 'Type',
        'audience' => 'Audience',
        'display' => 'Shown as',
        'category' => 'Category',
        'source_locale' => 'Original language',
        'starts_at' => 'Starts at',
        'ends_at' => 'Ends at',
        'button_text' => 'Button text',
        'button_link' => 'Button link',
        'created_by' => 'Created by',
        'created_at' => 'Created at',
        'updated_at' => 'Updated at',
    ],

    'form' => [
        'display_description' => 'Choose how the announcement is shown first; the type, category and audience complete how and to whom it is shown.',
        'schedule_description' => 'When it starts and stops being shown.',
        'button_description' => 'An optional action that takes the user to another page. Its text is written in each language of the content.',
        'type_hint' => 'Sets the color and urgency the announcement is shown with.',
        'category_hint' => 'The label users see on the cards and on the guest banner.',
        'audience_hint' => 'Which users see the announcement.',
        'has_button' => 'Has button',
        'ends_at_helper' => 'Leave empty to keep it until it is unpublished.',
        'button_link_helper' => 'An https:// address or a path of this site, such as /setting/two-factor-authentication.',
        'button_link_invalid' => 'The link must start with https:// or be a path of this site starting with /.',
        'overlapping_slot_heading' => 'This announcement might not be shown',
        'overlapping_slot' => '{0} Its dates overlap :title (:dates). Only one announcement is shown as :display at a time.|{1} Its dates overlap :title (:dates) and :count more announcement. Only one announcement is shown as :display at a time.|[2,*] Its dates overlap :title (:dates) and :count more announcements. Only one announcement is shown as :display at a time.',
        'reapproval_notice_heading' => 'Changes need approval',
        'reapproval_notice_description' => 'Saving changes to an approved announcement sends it back for review before the updated content is shown.',
        'banner_audience_helper' => 'Only guests see the banner, on the landing page, so its audience is always everyone.',
        'card_image_hint' => 'Announcements with an image look best as a feed or corner card.',
        'translations_helper' => 'Translations are optional. Users whose language has no translation see the original text.',
        'translation_requires_title_and_body' => 'A translation needs both a title and a message.',
    ],

    'options' => [
        'status' => [
            'draft' => 'Draft',
            'in_review' => 'In review',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ],
        'type' => [
            'info' => 'Information',
            'warning' => 'Warning',
            'critical' => 'Critical',
        ],
        'audience' => [
            'all' => 'Everyone',
            'authenticated' => 'Signed-in users',
            'without_two_factor' => 'Users without two-factor authentication',
        ],
        'display' => [
            'banner' => 'Guest banner',
            'toast' => 'Notice stack',
            'card' => 'Corner card',
            'feed' => 'Feed card',
            'dialog' => 'Dialog',
            'banner_description' => 'A thin bar above the landing page header that only guests see. Best for launches and one-line news.',
            'toast_description' => 'Short text notices shown one at a time with a counter. Best for maintenance, slowdowns and quick changes; no image.',
            'card_description' => 'A card with an image and an action in the bottom corner of every page. Best for calls to action with a deadline, such as surveys and events.',
            'feed_description' => 'A card with an image and an action above the posts of the home page, without interrupting. Best for new features, campaigns and stories.',
            'dialog_description' => 'A window the user must close before going on. Keep it for critical notices that need an action.',
        ],
        'category' => [
            'feature' => 'New feature',
            'maintenance' => 'Maintenance',
            'security' => 'Security',
            'community' => 'Community',
        ],
        'locale' => [
            'en' => 'English',
            'es' => 'Spanish',
        ],
    ],

    'table' => [
        'creator_picture' => 'Photo',
        'creator_picture_alt' => 'Profile picture of :name',
        'starts' => 'Starts',
        'languages' => 'Languages',
        'ends' => 'Ends',
        'no_end_date' => 'No end date',
        'deleted_user' => 'Deleted user',
        'clicks' => 'Clicks',
    ],

    'filters' => [
        'status' => 'Status',
        'type' => 'Type',
        'audience' => 'Audience',
        'display' => 'Shown as',
        'visible_between' => 'Visible between',
        'visible_from' => 'From',
        'visible_until' => 'Until',
        'visible_from_indicator' => 'Visible from :date',
        'visible_until_indicator' => 'Visible until :date',
        'created_by_me' => 'Created by me',
    ],

    'tabs' => [
        'pending_review' => 'Pending review',
        'scheduled' => 'Scheduled',
        'active' => 'Active',
        'expired' => 'Expired',
        'active_dialogs' => 'Active dialogs',
        'all' => 'All',
        'active_dialogs_tooltip' => 'Dialogs interrupt users until they close them.',
    ],

    'overlap' => [
        'dates' => 'from :start to :end',
        'dates_open' => 'from :start, with no end date',
    ],

    'infolist' => [
        'overlap' => [
            'label' => 'Dates overlap with',
            'description' => 'Only one announcement is shown as :display at a time; while they overlap, users see only one.',
        ],
    ],

    'review_history' => [
        'heading' => 'Review history',
        'description' => 'Every submission, approval and rejection of the announcement, with who made it and their comment.',
        'profile_picture' => 'Photo',
        'profile_picture_alt' => 'Profile picture of :name',
        'action' => 'Action',
        'comment' => 'Review comment',
        'actor' => 'Performed by',
    ],

    'review_actions' => [
        'submitted' => 'Submitted for review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'resubmitted' => 'Resubmitted for review',
    ],

    'actions' => [
        'preview' => 'Preview',
        'preview_heading' => 'Banner preview',
        'close' => 'Close',
        'duplicate' => 'Duplicate',
        'duplicate_description' => 'The copy starts tomorrow and has no end date, so it is not shown before you review it.',
        'duplicated' => 'Announcement duplicated',
        'unpublish' => 'Unpublish now',
        'unpublish_description' => 'Users stop seeing this announcement right away.',
        'unpublished' => 'Announcement unpublished',
        'no_longer_running' => 'The announcement is no longer running.',
        'administrator_only' => 'Only a signed-in administrator can change announcements.',
        'review_comment' => 'Review comment',
        'review_action_failed' => 'The announcement could not be updated. Refresh the page and try again.',
        'bulk_unpublish' => [
            'label' => 'Unpublish now',
            'modal_description' => 'Users stop seeing the selected running announcements right away. The ones that are not running or that you cannot edit are skipped.',
            'unpublished' => '{0} No announcement was unpublished.|{1} :count announcement was unpublished.|[2,*] :count announcements were unpublished.',
            'skipped' => '{1} :count announcement was skipped because it is not running or you cannot edit it.|[2,*] :count announcements were skipped because they are not running or you cannot edit them.',
        ],
        'submit_for_review' => [
            'label' => 'Submit for review',
            'modal_heading' => 'Submit announcement for review',
            'modal_description' => 'A reviewer must approve or reject this announcement before it is shown to users.',
            'submit' => 'Submit for review',
        ],
        'approve' => [
            'label' => 'Approve',
            'modal_heading' => 'Approve announcement',
            'submit' => 'Approve',
            'overlap_warning' => '{1} Its dates overlap :titles, which is also shown as :display. Only one is seen at a time.|[2,*] Its dates overlap :titles, which are also shown as :display. Only one is seen at a time.',
        ],
        'reject' => [
            'label' => 'Reject',
            'modal_heading' => 'Reject announcement',
            'submit' => 'Reject',
        ],
    ],

    'notifications' => [
        'submitted' => [
            'title' => 'Announcement needs review',
            'body' => 'A system announcement was submitted for review.',
            'open' => 'Review announcement',
        ],
        'approved' => [
            'title' => 'Announcement approved',
            'body' => 'Your announcement was approved.',
            'body_with_comment' => 'Your announcement was approved. Review comment: :comment',
            'open' => 'View announcement',
        ],
        'rejected' => [
            'title' => 'Announcement rejected',
            'body' => 'Your announcement was rejected. Review comment: :comment',
            'open' => 'View announcement',
        ],
        'unpublished' => [
            'title' => 'Announcement unpublished',
            'body' => 'Another administrator unpublished your announcement, and users no longer see it.',
            'open' => 'View announcement',
        ],
    ],

    'placeholders' => [
        'no_image' => 'No image',
        'no_end_date' => 'No end date',
        'no_button' => 'No button',
        'deleted_user' => 'Deleted user',
        'no_translation' => 'Not translated: users who speak this language see the original text.',
    ],

    'preview' => [
        'acknowledge' => 'Understood',
        'close_disabled' => 'Close (disabled in preview)',
        'shown_as' => 'Shown as :display to :audience',
        'final_look_note' => 'The final appearance in the application may differ slightly.',
    ],

    'widgets' => [
        'overview' => [
            'heading' => 'Announcements overview',
            'visible_now' => 'Visible now',
            'visible_now_empty' => 'No approved announcement is shown now',
            'pending_review' => 'Waiting for review',
            'pending_review_empty' => 'No announcements to review',
            'pending_review_oldest' => 'The oldest has waited :time',
            'pending_review_description' => 'Announcements sent for review',
            'starting_soon' => 'Starting soon',
            'starting_soon_next' => 'Next: :title, :time',
            'starting_soon_empty' => 'No approved announcement starts in the next :days days',
            'dismissals' => 'Closes in 7 days',
            'dismissals_most_closed' => 'Most closed: :title',
            'dismissals_empty' => 'No user closed an announcement this week',
            'clicks' => 'Clicks in 7 days',
            'clicks_most_clicked' => 'Most clicked: :title',
            'clicks_empty' => 'No user clicked an announcement button this week',
        ],
        'performance' => [
            'heading' => 'Announcement performance',
            'visibility' => 'Visibility',
            'visible' => 'Visible',
            'scheduled' => 'Scheduled',
            'ended' => 'Ended',
            'not_shown' => 'Not shown',
            'visible_until' => 'Ends :time',
            'visible_no_end' => 'No end date',
            'starts_in' => 'Starts :time',
            'ended_ago' => 'Ended :time',
            'not_approved' => 'Status: :status',
            'dismissals' => 'Closes',
            'dismissals_description' => 'Per day, over the last :days days',
            'dismissals_empty' => 'Nobody has closed it yet',
            'reach' => 'Reach',
            'reach_description' => ':users of :audience users in its audience closed it',
            'reach_guests' => 'Guests close it in their browser, so it is not counted',
            'reach_unavailable' => 'Its audience has no users yet',
            'clicks' => 'Button clicks',
            'clicks_rate' => ':rate of its audience clicked the button (:users of :audience users)',
            'clicks_empty' => 'Nobody has clicked the button yet',
            'clicks_no_button' => 'It has no button',
            'clicks_guests' => 'Guest clicks are not counted',
        ],
    ],
];
