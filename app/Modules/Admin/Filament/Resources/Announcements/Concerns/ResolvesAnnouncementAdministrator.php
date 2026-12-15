<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Concerns;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use LogicException;

trait ResolvesAnnouncementAdministrator
{
    /**
     * The signed-in administrator who changes the announcement; without one the panel is misconfigured.
     */
    private static function administrator(): User
    {
        $authenticatedUser = Filament::auth()->user();

        throw_unless(
            $authenticatedUser instanceof User,
            LogicException::class,
            TranslatedText::of('admin/announcements.actions.administrator_only'),
        );

        return $authenticatedUser;
    }

    /**
     * The signed-in administrator who submits, approves or rejects the announcement; without one the request is
     * refused with a 403, like any other review the administrator may not make.
     */
    private static function reviewAdministrator(): User
    {
        $authenticatedUser = Filament::auth()->user();

        abort_unless($authenticatedUser instanceof User, 403);

        return $authenticatedUser;
    }

    /**
     * Whether the signed-in administrator may review announcements.
     */
    private static function canReviewAnnouncements(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminAnnouncementsReview->value);
    }
}
