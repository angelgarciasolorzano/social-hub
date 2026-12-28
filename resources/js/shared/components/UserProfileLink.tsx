import type { JSX } from "react";

import { Link } from "@inertiajs/react";

import { show } from "@/shared/wayfinder/routes/profile";

import { profilePicturePlaceholder } from "../assets";
import { validImage } from "../lib";
import { cn } from "../lib/utils";
import { Avatar, AvatarFallback, AvatarImage } from "./shadcn/ui/avatar";

interface ProfileUser {
  id: number;
  name: string;
  profilePicture?: string | null;
}

interface UserProfileLinkProps {
  className?: string;
  deletedUserLabel: string;
  user: null | Pick<ProfileUser, "id" | "name">;
}

export function UserProfileLink({
  className,
  deletedUserLabel,
  user,
}: UserProfileLinkProps): JSX.Element {
  if (user === null) {
    return (
      <span className={cn("font-semibold text-muted-foreground", className)}>
        {deletedUserLabel}
      </span>
    );
  }

  return (
    <Link
      className={cn(
        "rounded-sm font-semibold wrap-anywhere outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring",
        className,
      )}
      href={show(user.id)}
    >
      {user.name}
    </Link>
  );
}

interface UserProfilePictureProps {
  className?: string;
  user: null | ProfileUser;
}

// The name next to the picture is the link that the keyboard and screen readers use, so this one stays out of both.
export function UserProfilePicture({ className, user }: UserProfilePictureProps): JSX.Element {
  const picture = (
    <Avatar className={className}>
      <AvatarImage alt="" src={validImage(user?.profilePicture, profilePicturePlaceholder)} />

      <AvatarFallback>{user?.name.charAt(0).toUpperCase()}</AvatarFallback>
    </Avatar>
  );

  if (user === null) return picture;

  return (
    <Link
      aria-hidden="true"
      className="h-fit shrink-0 rounded-full"
      href={show(user.id)}
      tabIndex={-1}
    >
      {picture}
    </Link>
  );
}
