import { useCallback, useEffect, useMemo, useState, useSyncExternalStore } from "react";

import { http, router } from "@inertiajs/react";

import { toast } from "sonner";

import {
  AnnouncementDisplay,
  type AnnouncementDisplayValues,
} from "@/modules/announcement/enums/announcementDisplay";
import type { Announcement, Translate } from "@/modules/announcement/types/announcement";
import {
  addGuestDismissedId,
  getClosedAnnouncementIds,
  getServerClosedAnnouncementIds,
  markAnnouncementClosed,
  markAnnouncementOpen,
  subscribeToClosedAnnouncements,
  syncClosedAnnouncementsVisitor,
} from "@/modules/announcement/utils/announcementDismissalStorage";

import { dismiss } from "@/shared/wayfinder/actions/App/Modules/Announcement/Controllers/AnnouncementDismissalController";

import { translate, type Translations } from "@/shared/lib/translation";

const TOO_MANY_REQUESTS_STATUS = 429;

export type { Translate } from "@/modules/announcement/types/announcement";

type AnnouncementsByDisplay = Record<AnnouncementDisplayValues, Announcement[]>;

interface UseAnnouncementDismissReturn {
  announcementsByDisplay: AnnouncementsByDisplay;
  closeAnnouncement: (announcement: Announcement) => void;
  closeAnnouncements: (announcements: Announcement[]) => void;
  isAuthenticated: boolean;
  t: Translate;
}

/**
 * Follow the announcements, the signed-in user and the texts of every visit, and close an announcement where it
 * belongs. It reads the page props from Inertia's `navigate` event, so it also works outside the page tree, where
 * `usePage()` is not available. A close hides the announcement at once in every view through the shared store; for a
 * signed-in user it is sent to the server, several in a row if needed, and the announcement comes back with a
 * translated error if the request fails. A guest's close stays in `localStorage`.
 *
 * @param initialPageProps The props of the first page.
 * @returns The announcements left to show grouped by display, in the server's order, the texts and how to close them.
 */
export function useAnnouncementDismiss(
  initialPageProps: Record<string, unknown>,
): UseAnnouncementDismissReturn {
  const [pageProps, setPageProps] = useState<Record<string, unknown>>(initialPageProps);

  const closedAnnouncementIds = useSyncExternalStore<ReadonlySet<number>>(
    subscribeToClosedAnnouncements,
    getClosedAnnouncementIds,
    getServerClosedAnnouncementIds,
  );

  useEffect(() => {
    syncClosedAnnouncementsVisitor(visitorKeyOf(initialPageProps));

    return router.on("navigate", (event) => {
      syncClosedAnnouncementsVisitor(visitorKeyOf(event.detail.page.props));
      setPageProps(event.detail.page.props);
    });
  }, [initialPageProps]);

  const isAuthenticated = useMemo<boolean>(() => isAuthenticatedPage(pageProps), [pageProps]);

  const translations = useMemo<Translations>(() => translationsOf(pageProps), [pageProps]);

  const t = useCallback<Translate>(
    (key, replacements) => translate(translations, key, replacements),
    [translations],
  );

  const closeAnnouncement = useCallback<(announcement: Announcement) => void>(
    (announcement) => {
      markAnnouncementClosed(announcement.id);

      if (!isAuthenticated) {
        addGuestDismissedId(announcement.id);

        return;
      }

      http
        .getClient()
        .request({
          headers: { Accept: "application/json" },
          method: "post",
          url: dismiss(announcement.id).url,
        })
        .catch((error: unknown) => {
          markAnnouncementOpen(announcement.id);

          toast.error(
            t(
              responseStatusOf(error) === TOO_MANY_REQUESTS_STATUS
                ? "announcement/system.errors.too_many_attempts"
                : "announcement/system.errors.dismiss_failed",
            ),
          );
        });
    },
    [isAuthenticated, t],
  );

  const closeAnnouncements = useCallback<(announcements: Announcement[]) => void>(
    (announcements) => {
      for (const announcement of announcements) {
        closeAnnouncement(announcement);
      }
    },
    [closeAnnouncement],
  );

  const announcementsByDisplay = useMemo<AnnouncementsByDisplay>(() => {
    const groupedAnnouncements: AnnouncementsByDisplay = {
      [AnnouncementDisplay.BANNER]: [],
      [AnnouncementDisplay.CARD]: [],
      [AnnouncementDisplay.DIALOG]: [],
      [AnnouncementDisplay.FEED]: [],
      [AnnouncementDisplay.TOAST]: [],
    };

    for (const announcement of sharedAnnouncementsOf(pageProps)) {
      if (!closedAnnouncementIds.has(announcement.id)) {
        groupedAnnouncements[announcement.display].push(announcement);
      }
    }

    return groupedAnnouncements;
  }, [closedAnnouncementIds, pageProps]);

  return { announcementsByDisplay, closeAnnouncement, closeAnnouncements, isAuthenticated, t };
}

/**
 * Read the `announcements` shared prop of a page.
 *
 * @param pageProps The page props.
 * @returns The announcements, or none when the page did not receive them.
 */
export function sharedAnnouncementsOf(pageProps: Record<string, unknown>): Announcement[] {
  const announcements = pageProps["announcements"];

  return Array.isArray(announcements) ? (announcements as Announcement[]) : [];
}

/**
 * Check whether a page was rendered for a signed-in user.
 *
 * @param pageProps The page props.
 * @returns Whether the `auth.user` shared prop is set.
 */
export function isAuthenticatedPage(pageProps: Record<string, unknown>): boolean {
  const auth = pageProps["auth"];

  return typeof auth === "object" && auth !== null && "user" in auth && auth.user !== null;
}

/**
 * Identify who the page was rendered for, so closes are not shared between accounts.
 *
 * @param pageProps The page props.
 * @returns The signed-in user's id, or `guest`.
 */
function visitorKeyOf(pageProps: Record<string, unknown>): string {
  const auth = pageProps["auth"];

  if (typeof auth !== "object" || auth === null || !("user" in auth)) {
    return "guest";
  }

  const { user } = auth;

  return typeof user === "object" && user !== null && "id" in user && typeof user.id === "number"
    ? `user:${user.id}`
    : "guest";
}

/**
 * Read the `translations` shared prop of a page.
 *
 * @param pageProps The page props.
 * @returns The translation groups, or none when the page did not receive them.
 */
function translationsOf(pageProps: Record<string, unknown>): Translations {
  const translations = pageProps["translations"];

  return typeof translations === "object" && translations !== null
    ? (translations as Translations)
    : {};
}

/**
 * Read the HTTP status of a failed request.
 *
 * @param error What the request rejected with.
 * @returns The status of the response, or null when the request never got one (a network error).
 */
function responseStatusOf(error: unknown): null | number {
  if (typeof error !== "object" || error === null || !("response" in error)) {
    return null;
  }

  const { response } = error;

  return typeof response === "object" &&
    response !== null &&
    "status" in response &&
    typeof response.status === "number"
    ? response.status
    : null;
}
