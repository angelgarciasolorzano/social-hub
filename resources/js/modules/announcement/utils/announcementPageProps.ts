import type { Announcement } from "@/modules/announcement/types/announcement";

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
