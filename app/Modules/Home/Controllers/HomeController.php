<?php

declare(strict_types=1);

namespace App\Modules\Home\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comment\Props\CommentThreadProps;
use App\Modules\Post\Models\Post;
use App\Modules\Post\Props\RefreshedPostProps;
use App\Modules\Post\Resources\PostResource;
use App\Modules\User\Models\User;
use App\Support\Translation\FrontendTranslations;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(
        CommentThreadProps $commentThreadProps,
        RefreshedPostProps $refreshedPostProps,
        FrontendTranslations $frontendTranslations,
    ): Response {
        $viewer = Auth::user();

        abort_unless($viewer instanceof User, 401);

        $frontendTranslations->use('home/feed', 'notification/center', 'post/card', 'comment/thread');

        return Inertia::render('home/Home', [
            'posts' => Inertia::scroll(fn (): AnonymousResourceCollection => PostResource::collection(
                Post::with(['user.media', 'media'])
                    ->visibleTo($viewer)
                    ->withEngagementFor($viewer)
                    ->orderByDesc('id')
                    ->cursorPaginate(10),
            )),
            $refreshedPostProps,
            $commentThreadProps,
        ]);
    }
}
