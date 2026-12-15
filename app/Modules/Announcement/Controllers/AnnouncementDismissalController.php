<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;

class AnnouncementDismissalController extends Controller
{
    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * Hide the announcement for the authenticated user. Repeating it (a double click or two tabs)
     * changes nothing, so the answer is always the same.
     */
    #[Authorize('dismiss', 'announcement')]
    public function dismiss(Request $request, Announcement $announcement): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        AnnouncementDismissal::query()->insertOrIgnore([
            'announcement_id' => $announcement->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        return response()->json(['dismissed' => true]);
    }
}
