<?php

declare(strict_types=1);

namespace App\Modules\User\Profile\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comment\Props\CommentThreadProps;
use App\Modules\Friendship\Props\ProfileFriendshipProps;
use App\Modules\Post\Models\Post;
use App\Modules\Post\Props\RefreshedPostProps;
use App\Modules\Post\Resources\PostResource;
use App\Modules\User\Models\User;
use App\Modules\User\Resources\UserResource;
use App\Support\Translation\FrontendTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(
        private readonly CommentThreadProps $commentThreadProps,
        private readonly RefreshedPostProps $refreshedPostProps,
    ) {}

    /**
     * Show the authenticated user their own profile.
     */
    public function index(Request $request, FrontendTranslations $frontendTranslations): Response
    {
        $viewer = $this->viewer($request);

        return $this->profilePage($request, $viewer, $viewer, $frontendTranslations);
    }

    /**
     * Show the profile of a user, whose posts are only for them and their friends.
     */
    public function show(Request $request, User $user, FrontendTranslations $frontendTranslations): Response
    {
        return $this->profilePage($request, $user, $this->viewer($request), $frontendTranslations);
    }

    /**
     * Render the profile. Whoever cannot see the posts gets an empty list and `canSeePosts` in false, never the posts.
     */
    private function profilePage(
        Request $request,
        User $profileUser,
        User $viewer,
        FrontendTranslations $frontendTranslations,
    ): Response {
        $frontendTranslations->use('notification/center', 'post/card', 'comment/thread', 'profile/page');

        return Inertia::render('profile/Profile', [
            'user' => new UserResource($profileUser)->resolve($request),
            'canSeePosts' => fn (): bool => Post::canSeePostsOf($viewer, $profileUser),
            'posts' => Inertia::scroll(fn (): AnonymousResourceCollection => PostResource::collection(
                Post::with(['user.media', 'media'])
                    ->visibleTo($viewer)
                    ->withEngagementFor($viewer)
                    ->where('user_id', $profileUser->id)
                    ->orderByDesc('id')
                    ->cursorPaginate(10),
            )),
            $this->refreshedPostProps,
            $this->commentThreadProps,
            ProfileFriendshipProps::for($profileUser, $viewer),
        ]);
    }

    /**
     * Get the authenticated user, who is the one that sees the engagement of the listed posts.
     */
    private function viewer(Request $request): User
    {
        $viewer = $request->user();

        abort_unless($viewer instanceof User, 401);

        return $viewer;
    }
}
