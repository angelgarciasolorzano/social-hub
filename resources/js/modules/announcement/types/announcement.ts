export const AnnouncementType = {
  CRITICAL: "critical",
  INFO: "info",
  WARNING: "warning",
} as const;

export type AnnouncementTypeValues = (typeof AnnouncementType)[keyof typeof AnnouncementType];

export const AnnouncementCategory = {
  COMMUNITY: "community",
  FEATURE: "feature",
  MAINTENANCE: "maintenance",
  SECURITY: "security",
} as const;

export type AnnouncementCategoryValues =
  (typeof AnnouncementCategory)[keyof typeof AnnouncementCategory];

export const AnnouncementDisplay = {
  BANNER: "banner",
  CARD: "card",
  DIALOG: "dialog",
  FEED: "feed",
  TOAST: "toast",
} as const;

export type AnnouncementDisplayValues =
  (typeof AnnouncementDisplay)[keyof typeof AnnouncementDisplay];

export interface Announcement {
  bodyHtml: string;
  buttonLabel: null | string;
  buttonUrl: null | string;
  category: AnnouncementCategoryValues;
  display: AnnouncementDisplayValues;
  id: number;
  imageUrl: null | string;
  locale: string;
  title: string;
  type: AnnouncementTypeValues;
}
