<?php

declare(strict_types=1);

namespace App\Modules\Announcement\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;

class AnnouncementClickController extends Controller
{
    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * Record that the authenticated user clicked the announcement's button. Only the first click counts, so a
     * repeated request changes nothing and gets the same answer. Clicks are a metric, not an audited action.
     */
    #[Authorize('click', 'announcement')]
    public function click(Request $request, Announcement $announcement): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        AnnouncementClick::query()->insertOrIgnore([
            'announcement_id' => $announcement->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        return response()->json(['clicked' => true]);
    }
}
