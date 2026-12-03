<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Filament\Facades\Filament;
use LogicException;

trait ResolvesAnnouncementAdministrator
{
    /**
     * The signed-in administrator who changes the announcement.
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
}
