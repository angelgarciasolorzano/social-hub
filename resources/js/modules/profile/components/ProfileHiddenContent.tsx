import type { JSX } from "react";

import { LuLock } from "react-icons/lu";

import type { FriendshipState } from "@/modules/friendship/types/friendshipSearch";

import { useTranslation } from "@/shared/hooks";

const HIDDEN_CONTENT_DESCRIPTION_KEYS: Record<FriendshipState, string> = {
  friends: "profile/page.hidden.unavailable",
  none: "profile/page.hidden.no_relationship",
  request_received: "profile/page.hidden.request_received",
  request_sent: "profile/page.hidden.request_sent",
};

interface ProfileHiddenContentProps {
  friendshipState: FriendshipState | null;
}

function ProfileHiddenContent({ friendshipState }: ProfileHiddenContentProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col items-center gap-1.5 border-t px-4 pt-7 pb-8 text-center">
      <span className="flex size-14 items-center justify-center rounded-full border-[1.5px] border-foreground">
        <LuLock aria-hidden="true" className="size-6" />
      </span>

      <h2 className="mt-3 text-lg font-semibold text-balance">{t("profile/page.hidden.title")}</h2>

      <p className="text-[15px] text-balance text-muted-foreground" role="status">
        {t(HIDDEN_CONTENT_DESCRIPTION_KEYS[friendshipState ?? "friends"])}
      </p>
    </section>
  );
}

export default ProfileHiddenContent;
