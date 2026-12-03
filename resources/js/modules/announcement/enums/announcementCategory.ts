export const AnnouncementCategory = {
  COMMUNITY: "community",
  FEATURE: "feature",
  MAINTENANCE: "maintenance",
  SECURITY: "security",
} as const;

export type AnnouncementCategoryValues =
  (typeof AnnouncementCategory)[keyof typeof AnnouncementCategory];
