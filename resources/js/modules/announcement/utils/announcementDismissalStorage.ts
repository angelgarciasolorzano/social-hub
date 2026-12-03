/**
 * The announcements closed in this browser, shared by every view that shows one (the guest banner, the notice stack,
 * the corner card, the feed card and the dialog), so a close in one of them hides the announcement in all.
 * A guest's closes also live in `localStorage`, since only the browser remembers them; they are never sent to the
 * server, because the guest banner is the only announcement a guest sees and signed-in users never see it.
 */
const GUEST_DISMISSED_KEY = "social-hub.announcements.dismissed";

type ClosedAnnouncementsListener = () => void;

const EMPTY_CLOSED_ANNOUNCEMENT_IDS: ReadonlySet<number> = new Set<number>();

const closedAnnouncementsListeners = new Set<ClosedAnnouncementsListener>();

let closedAnnouncementIds: null | ReadonlySet<number> = null;

let closedAnnouncementsVisitor: null | string = null;

/**
 * Listen to the closed announcements, for `useSyncExternalStore`.
 *
 * @param listener Called after an announcement is closed or comes back.
 * @returns A function that stops listening.
 */
export function subscribeToClosedAnnouncements(listener: ClosedAnnouncementsListener): () => void {
  closedAnnouncementsListeners.add(listener);

  return () => {
    closedAnnouncementsListeners.delete(listener);
  };
}

/**
 * Tie the closed announcements to the visitor of the page, and forget them when another one signs in or the user
 * signs out without a full reload, so one account's closes never hide announcements from the next one. The guest's
 * closes come back from `localStorage`.
 *
 * @param visitorKey The signed-in user's id, or `guest`.
 */
export function syncClosedAnnouncementsVisitor(visitorKey: string): void {
  const previousVisitor = closedAnnouncementsVisitor;

  closedAnnouncementsVisitor = visitorKey;

  if (previousVisitor === null || previousVisitor === visitorKey) {
    return;
  }

  replaceClosedAnnouncementIds(new Set<number>(readGuestDismissedIds()));
}

/**
 * Read the announcements closed in this browser; the first read loads the guest's closes from `localStorage`.
 *
 * @returns The ids of the closed announcements, the same set until one changes.
 */
export function getClosedAnnouncementIds(): ReadonlySet<number> {
  closedAnnouncementIds ??= new Set<number>(readGuestDismissedIds());

  return closedAnnouncementIds;
}

/**
 * Read the closed announcements while rendering on the server, where nothing was closed yet.
 *
 * @returns An empty set.
 */
export function getServerClosedAnnouncementIds(): ReadonlySet<number> {
  return EMPTY_CLOSED_ANNOUNCEMENT_IDS;
}

/**
 * Hide an announcement in every view right away.
 *
 * @param announcementId Id of the closed announcement.
 */
export function markAnnouncementClosed(announcementId: number): void {
  const currentIds = getClosedAnnouncementIds();

  if (currentIds.has(announcementId)) {
    return;
  }

  replaceClosedAnnouncementIds(new Set<number>([...currentIds, announcementId]));
}

/**
 * Show an announcement again, when the server could not store its close.
 *
 * @param announcementId Id of the announcement to show again.
 */
export function markAnnouncementOpen(announcementId: number): void {
  const currentIds = getClosedAnnouncementIds();

  if (!currentIds.has(announcementId)) {
    return;
  }

  replaceClosedAnnouncementIds(
    new Set<number>([...currentIds].filter((closedId) => closedId !== announcementId)),
  );
}

/**
 * Read the announcements a guest closed in this browser.
 *
 * @returns The stored announcement ids, or an empty list when the storage is unavailable or holds an invalid value.
 */
export function readGuestDismissedIds(): number[] {
  try {
    const storedValue = storageOf()?.getItem(GUEST_DISMISSED_KEY) ?? null;

    if (storedValue === null) {
      return [];
    }

    const parsedValue: unknown = JSON.parse(storedValue);

    return Array.isArray(parsedValue) ? parsedValue.filter(isAnnouncementId) : [];
  } catch {
    return [];
  }
}

/**
 * Remember that a guest closed an announcement in this browser.
 *
 * @param announcementId Id of the closed announcement.
 * @returns Whether the close was stored.
 */
export function addGuestDismissedId(announcementId: number): boolean {
  const storedIds = readGuestDismissedIds();

  if (storedIds.includes(announcementId)) {
    return true;
  }

  try {
    const storage = storageOf();

    storage?.setItem(GUEST_DISMISSED_KEY, JSON.stringify([...storedIds, announcementId]));

    return storage !== null;
  } catch {
    return false;
  }
}

/**
 * Replace the closed announcements and tell every listener.
 *
 * @param nextIds The new set of closed announcement ids.
 */
function replaceClosedAnnouncementIds(nextIds: ReadonlySet<number>): void {
  closedAnnouncementIds = nextIds;

  for (const listener of closedAnnouncementsListeners) {
    listener();
  }
}

/**
 * Get the browser's `localStorage`; reading it can throw when the browser blocks it.
 *
 * @returns The storage, or null outside the browser.
 */
function storageOf(): null | Storage {
  if (typeof window === "undefined") {
    return null;
  }

  return window.localStorage;
}

/**
 * Check that a stored value is a valid announcement id.
 *
 * @param value Value read from the storage.
 * @returns Whether the value is a positive integer.
 */
function isAnnouncementId(value: unknown): value is number {
  return typeof value === "number" && Number.isInteger(value) && value > 0;
}
