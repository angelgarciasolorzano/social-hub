import type { JSX } from "react";

import { InfiniteScroll, Link, usePage } from "@inertiajs/react";

import { GoPlus } from "react-icons/go";
import { MdOutlineEditNote } from "react-icons/md";

import { index as friendshipsIndex } from "@/shared/wayfinder/routes/friendships";

import { Button } from "@/shared/components/shadcn/ui/button";
import { Skeleton } from "@/shared/components/shadcn/ui/skeleton";

import { useTranslation } from "@/shared/hooks";
import { useDialog } from "@/shared/hooks/useDialog";

import { validImage } from "@/shared/lib";

import type { SharedData, User } from "@/shared/types";

import { profileCoverPlaceholder, profilePicturePlaceholder } from "@/shared/assets";

import FriendshipButton from "../friendship/components/ui/FriendshipButton";
import { reloadFriendshipDependentProps } from "../friendship/utils/reloadFriendshipDependentProps";
import { HomeLayout } from "../home";
import { PostCard, type PostCollection, PostDialog, useRefreshOpenedPost } from "../post";
import ProfileCover from "./components/ProfileCover";
import ProfileHiddenContent from "./components/ProfileHiddenContent";
import ProfilePicture from "./components/ProfilePicture";
import { useProfilePosts } from "./hooks/useProfilePosts";
import type { ProfileFriendship } from "./types/profileFriendship";

interface ProfileProps {
  canSeePosts: boolean;
  posts: PostCollection;
  profileFriendship: ProfileFriendship;
  user: User;
}

function Profile(props: ProfileProps): JSX.Element {
  const { canSeePosts, posts, profileFriendship, user } = props;

  const { open, setOpen } = useDialog();
  const { component, props: pageProps } = usePage<SharedData>();
  const { t, tChoice } = useTranslation();
  const { isLoadingPosts } = useProfilePosts(canSeePosts);

  useRefreshOpenedPost();

  const friendsCountText = tChoice(
    "friendship/button.profile.friends_count",
    profileFriendship.friendsCount,
    { count: profileFriendship.friendsCount },
  );

  return (
    <HomeLayout>
      <div className="flex flex-col gap-4 px-4 py-3">
        <div className="relative">
          <ProfileCover
            coverImage={validImage(user.coverImage, profileCoverPlaceholder)}
            userName={user.name}
          />

          <ProfilePicture
            profilePicture={validImage(user.profilePicture, profilePicturePlaceholder)}
            userName={user.name}
          />
        </div>

        <div className="px-6 pt-8">
          <h1 className="text-lg font-bold dark:text-white">{user.name}</h1>

          <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm font-medium text-gray-600 dark:text-gray-400">
            {profileFriendship.isOwnProfile ? (
              <Link className="hover:underline" href={friendshipsIndex()}>
                {friendsCountText}
              </Link>
            ) : (
              <span>{friendsCountText}</span>
            )}

            {!profileFriendship.isOwnProfile && profileFriendship.mutualFriendsCount > 0 && (
              <span>
                {tChoice(
                  "friendship/button.profile.mutual_friends",
                  profileFriendship.mutualFriendsCount,
                  { count: profileFriendship.mutualFriendsCount },
                )}
              </span>
            )}
          </div>
        </div>

        {!profileFriendship.isOwnProfile && profileFriendship.friendshipState !== null && (
          <div className="flex px-6">
            <FriendshipButton
              friendshipId={profileFriendship.friendshipId}
              friendshipState={profileFriendship.friendshipState}
              key={user.id}
              mutualFriendsCount={profileFriendship.mutualFriendsCount}
              onChange={(friendshipState) => {
                reloadFriendshipDependentProps(component, friendshipState);
              }}
              profilePicture={user.profilePicture}
              userId={user.id}
              userName={user.name}
            />
          </div>
        )}

        <div className="flex items-center gap-4">
          {pageProps.auth.user.id === user.id && (
            <>
              <Button
                className="cursor-pointer bg-blue-700 hover:bg-blue-800 dark:bg-blue-600 dark:text-white dark:hover:bg-blue-700"
                onClick={() => {
                  setOpen(true);
                }}
              >
                <GoPlus className="h-4 w-4" />
                {t("profile/page.actions.add_post")}
              </Button>

              <Button className="cursor-pointer" variant="secondary">
                <MdOutlineEditNote className="h-4 w-4" />
                {t("profile/page.actions.edit_profile")}
              </Button>
            </>
          )}
        </div>

        {!canSeePosts && (
          <ProfileHiddenContent friendshipState={profileFriendship.friendshipState} />
        )}

        {canSeePosts && isLoadingPosts && <Skeleton className="h-40 rounded-xl" />}

        {canSeePosts && !isLoadingPosts && (
          <InfiniteScroll buffer={200} data="posts" preserveUrl>
            {({ loadingNext }) => (
              <div className="flex flex-col gap-8">
                {posts.data.map((post) => (
                  <PostCard key={post.id} post={post} />
                ))}

                {loadingNext && (
                  <div className="my-4">
                    <div className="h-24 animate-pulse rounded bg-gray-200" />
                  </div>
                )}
              </div>
            )}
          </InfiniteScroll>
        )}
      </div>

      <PostDialog open={open} setOpen={setOpen} />
    </HomeLayout>
  );
}

export default Profile;
