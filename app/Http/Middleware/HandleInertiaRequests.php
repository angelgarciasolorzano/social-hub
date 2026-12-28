<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Resources\AnnouncementBannerResource;
use App\Modules\Friendship\Props\FriendshipProps;
use App\Modules\Notification\Props\NotificationProps;
use App\Modules\User\Models\User;
use App\Modules\User\Resources\UserResource;
use App\Support\Translation\FrontendTranslations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Override;

class HandleInertiaRequests extends Middleware
{
    /**
     * Translation groups every page receives, on top of the ones its controller registers in
     * FrontendTranslations. `dates` feeds the date helpers that several modules use; `friendship/button`
     * and `home/sidebar` feed the friendship button and the sidebars of every page with `HomeLayout`;
     * `post/form` feeds the create-post dialog, whose button is in the header of that layout;
     * `announcement/system` feeds the system announcements, which any page can show.
     *
     * @var list<string>
     */
    private const array ALWAYS_SHARED_TRANSLATION_GROUPS = ['dates', 'friendship/button', 'home/sidebar', 'post/form', 'announcement/system'];

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    #[Override]
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    #[Override]
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        Inertia::share(new NotificationProps($request));
        Inertia::share(new FriendshipProps($request));

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim((string) $message), 'author' => trim((string) $author)],
            'auth' => [
                'user' => $request->user() ? new UserResource($request->user())->resolve($request) : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'notification' => fn () => $request->session()->get('notification'),
            'announcements' => fn (): array => $this->sharedAnnouncements($request),
            'locale' => Inertia::always(app()->getLocale()),
            'translations' => Inertia::always(fn (): array => resolve(FrontendTranslations::class)
                ->use(...self::ALWAYS_SHARED_TRANSLATION_GROUPS)
                ->toArray()),
        ];
    }

    /**
     * The system announcements the visitor should see now, serialized for the banner. Which ones and how many
     * of each presentation live in Announcement::shownTo(); this only serializes them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sharedAnnouncements(Request $request): array
    {
        $user = $request->user();

        return AnnouncementBannerResource::collection(Announcement::shownTo($user instanceof User ? $user : null))
            ->resolve($request);
    }
}
