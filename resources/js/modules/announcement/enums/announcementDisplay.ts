export const AnnouncementDisplay = {
  BANNER: "banner",
  CARD: "card",
  DIALOG: "dialog",
  FEED: "feed",
  TOAST: "toast",
} as const;

export type AnnouncementDisplayValues =
  (typeof AnnouncementDisplay)[keyof typeof AnnouncementDisplay];
