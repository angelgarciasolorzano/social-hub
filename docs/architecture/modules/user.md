# User

The User domain module lives in `app/Modules/User/` under the `App\Modules\User\` namespace. It owns the authenticatable model, profile, preferences, account settings, account status, two-factor settings and account events. Feature code is grouped under `Modules/AccountSettings/`, `Modules/AccountStatus/` and `Modules/TwoFactor/`.

> Keep this document in sync with the code when changing the module. `CLAUDE.md` keeps the short module map; this page records User-specific structure and invariants.

## Backend

- **Module infrastructure** lives at `app/Modules/User/`: `Models/`, `Enums/`, `Events/`, `Policies/`, `Providers/`, `Requests/`, `Resources/`, `Database/{Migrations,Factories,Seeders}/` and `routes/`. `UserServiceProvider` loads the module migrations and registers the route and event providers. The initial Laravel migrations remain in `database/migrations/`.
- **Profile and preferences** use `Profile/` and `Preferences/` within the module. `UserController` owns profile updates and image uploads; the route `POST user/image/{userImageType}` binds `UserImageType` by matching the route placeholder to the controller parameter.
- **Profile page (SOC-111):** `ProfileController::index` (own profile) and `show` render `profile/Profile` with `user`, `canSeePosts`, `posts`, `profileFriendship` (see [Friendship](friendship.md)) and the optional `refreshedPost`. Anyone signed in can open a profile and see the name, the pictures and the friend counts; its posts follow the access rule of [Post](content.md#post). Without access `canSeePosts` is `false` and `posts` arrives **empty**, also in a partial reload, so the page never receives what it hides. `UserResource` sends the email only to the person themselves.
- **Account settings** live in `Modules/AccountSettings/` and own the private settings controller, request, input Data, resource, last-login listener and tests. `AccountSettingsResource` serializes private settings; `UserResource` remains for public profile data. Password changes belong to Auth (`PUT /setting/password`) and run through `UpdatePasswordAction`; account deletion calls `Post::deleteWithEngagement()` before deleting the User, in one transaction.
- **Account status** lives in `Modules/AccountStatus/`. `users.status` is cast to `AccountStatus` (`active` / `suspended`) and is the source of truth. `AccountStatusService` remains a Service: its cohesive `suspend()` and `reactivate()` workflows validate the reason, lock and update the user, write the append-only `AccountStatusChange`, audit the change, and revoke trusted devices on suspension. It does not authorize; `UserPolicy` and the Admin actions do. Suspended accounts are rejected by login, the 2FA challenge, the Admin panel and the global active-account middleware.
- **Two-factor settings** live in `Modules/TwoFactor/` with their controller, enum, requests, recovery-code listener and tests. `TwoFactorStatus` (`disabled`, `pending`, `confirmed`) is the shared source for the `twoFactorStatus` prop. The recovery-code listener is registered by `UserEventServiceProvider`; trusted-device behavior remains owned by Auth.
- **Account events and images:** `Events/` contains `AccountUpdated`, `AccountImageUpdated` and `AccountDeleted`. Update events are dispatched only after persisted changes; image-update events are dispatched only after a successful upload.
- **Partial visits and 2FA setup:** `TwoFactorController::index` runs Fortify's `ensureStateIsValid()` on full visits, not on Inertia partial reloads. Fortify can otherwise discard an unconfirmed setup created moments earlier, causing the newly returned QR code and setup key to disappear before confirmation.

### Models

- `App\Modules\User\Models\User` extends `Authenticatable`, implements `HasMedia`, uses `TwoFactorAuthenticatable`, and owns profile/content, trusted-device and account-status relationships. It casts `status` to `AccountStatus` and exposes `isSuspended()`.
- `App\Modules\User\Models\AccountStatusChange` is the append-only suspension/reactivation record with its reason, `user()` and `changedBy()` relations. Its factory and `UserFactory::suspended()` provide test states.

### Tests

- Module tests are under `app/Modules/User/Tests/` (`Browser/`, `Crud/`, `Factories/`, `Models/`, `Notifications/` and `Translations/`). `Crud/ProfilePostVisibilityTest` covers who sees the posts and the email of a profile, and `Browser/ProfileHiddenContentBrowserTest` the notice and its change when the friendship changes.
- Feature tests are co-located under `app/Modules/User/Modules/{AccountSettings,AccountStatus,TwoFactor}/Tests/`, including the TwoFactor browser tests.
- User test folders are registered in `phpunit.xml` and use the shared helpers configured in `tests/Pest.php`.

## Frontend

- Account settings live in `resources/js/modules/setting/modules/accountSettings/`. The page composes the profile form, account summary, actions, privacy overview and display-only communication preferences. Password changes open `AccountSettingsPasswordDialog` and use Auth's `PUT /setting/password`; account deletion uses `user.destroy`. There is no standalone password settings page.
- `AccountSettingsSummaryCard` shows the read-only account-status badge from `accountSettings.status`, typed by the frontend `AccountStatus` mirror. Change the backend and frontend enum types together.
- Two-factor settings live in `resources/js/modules/setting/modules/twoFactor/`; shared OTP and recovery-code fields are under `modules/setting/shared/components/` and are also used by the trusted-device dialogs documented in [Auth](auth.md).
- **Public profile (`modules/profile/`, SOC-111):** when `canSeePosts` is `false`, `ProfileHiddenContent` takes the place of the posts: a lock, a title and a description chosen by `friendshipState` (no relationship, request sent, request received). With the state `friends` the description is neutral ("Their posts are not available"): that only happens when the friend's account is suspended, and neither "only their friends can see their posts", which would be false, nor the real reason, which is private, can be shown. `useProfilePosts` loads the posts again (`reset`) when `canSeePosts` changes, whoever changed the friendship, and `Profile` shows a skeleton meanwhile; any other change leaves the loaded pages as they are. The texts, including the ones of the dialog that confirms a new picture, live in `lang/{en,es}/profile/page.php`.
- Public profile pages use the profile and User resource contracts; private account settings stay out of `UserResource`.
