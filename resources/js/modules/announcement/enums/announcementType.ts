export const AnnouncementType = {
  CRITICAL: "critical",
  INFO: "info",
  WARNING: "warning",
} as const;

export type AnnouncementTypeValues = (typeof AnnouncementType)[keyof typeof AnnouncementType];
